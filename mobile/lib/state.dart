import 'dart:convert';

import 'package:flutter/foundation.dart' hide Category;
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'models.dart';

/// Selected city, the city list, and the city's catalog.
class StoreState extends ChangeNotifier {
  StoreState(this.api, this._prefs);

  final Api api;
  final SharedPreferences _prefs;
  static const _cityKey = 'city_id';

  bool initializing = true;
  String? initError;
  List<City> cities = [];
  City? city;

  bool catalogLoading = false;
  String? catalogError;
  List<Category> categories = [];
  List<Product> products = [];

  Future<void> init() async {
    initializing = true;
    initError = null;
    notifyListeners();
    try {
      cities = await api.cities();
      final savedId = _prefs.getInt(_cityKey);
      city = cities.where((c) => c.id == savedId).firstOrNull;
      if (city == null && cities.length == 1) {
        // Only one city served: no point asking.
        city = cities.first;
        await _prefs.setInt(_cityKey, city!.id);
      }
      initializing = false;
      notifyListeners();
      if (city != null) await loadCatalog();
    } catch (e) {
      initError = e.toString();
      initializing = false;
      notifyListeners();
    }
  }

  /// Re-fetch cities so admin changes (e.g. newly added delivery areas) show up without a restart.
  Future<void> refreshCities() async {
    final fresh = await api.cities();
    cities = fresh;
    final current = city;
    if (current != null) city = fresh.where((c) => c.id == current.id).firstOrNull ?? current;
    notifyListeners();
  }

  Future<void> selectCity(City c) async {
    city = c;
    await _prefs.setInt(_cityKey, c.id);
    products = [];
    notifyListeners();
    await loadCatalog();
  }

  Future<void> loadCatalog() async {
    final c = city;
    if (c == null) return;
    catalogLoading = true;
    catalogError = null;
    notifyListeners();
    try {
      final results = await Future.wait([api.categories(), api.products(cityId: c.id)]);
      categories = results[0] as List<Category>;
      products = results[1] as List<Product>;
    } catch (e) {
      catalogError = e.toString();
    } finally {
      catalogLoading = false;
      notifyListeners();
    }
  }

  List<Category> get topCategories => categories.where((c) => c.parentId == null).toList();

  /// The category and everything nested under it.
  Set<int> categoryTree(int rootId) {
    final ids = <int>{rootId};
    var added = true;
    while (added) {
      added = false;
      for (final c in categories) {
        if (c.parentId != null && ids.contains(c.parentId) && ids.add(c.id)) added = true;
      }
    }
    return ids;
  }

  List<Product> productsInCategory(int categoryId) {
    final tree = categoryTree(categoryId);
    return products.where((p) => p.categoryId != null && tree.contains(p.categoryId)).toList();
  }

  int productCount(int categoryId) => productsInCategory(categoryId).length;
}

/// Client-side cart, persisted on the device. The server re-prices it at checkout.
class CartState extends ChangeNotifier {
  CartState(this._prefs) {
    _load();
  }

  final SharedPreferences _prefs;
  static const _key = 'cart_v1';

  int? cityId;
  final Map<int, CartLine> _lines = {};
  String? couponCode;

  List<CartLine> get lines => _lines.values.toList();
  bool get isEmpty => _lines.isEmpty;
  int get itemCount => _lines.values.fold(0, (s, l) => s + l.quantity);
  double get estimatedSubtotal => _lines.values.fold(0.0, (s, l) => s + l.price * l.quantity);

  int quantityOf(int variantId) => _lines[variantId]?.quantity ?? 0;

  /// Adds [quantity] of a variant, capped at its stock/50 limit.
  /// Returns false when nothing (or not all of it) could be added because of that cap.
  bool add(Product p, Variant v, int forCityId, {int quantity = 1}) {
    if (cityId != null && cityId != forCityId) _lines.clear();
    cityId = forCityId;
    final existing = _lines[v.id];
    final cap = v.maxQuantity;
    final current = existing?.quantity ?? 0;
    if (cap < 1 || current >= cap) return false;
    final next = (current + quantity).clamp(1, cap);
    if (existing != null) {
      existing.quantity = next;
    } else {
      _lines[v.id] = CartLine(
        variantId: v.id,
        productId: p.id,
        productName: p.name,
        variantName: v.name,
        image: p.image,
        price: v.price,
        maxQuantity: cap,
        quantity: next,
      );
    }
    _save();
    return current + quantity <= cap;
  }

  /// Drop lines the server no longer recognises (e.g. a product removed, or a bag from another backend).
  void removeVariants(Iterable<int> variantIds) {
    var changed = false;
    for (final id in variantIds) {
      changed = _lines.remove(id) != null || changed;
    }
    if (changed) _save();
  }

  void setQuantity(int variantId, int qty) {
    final line = _lines[variantId];
    if (line == null) return;
    if (qty <= 0) {
      _lines.remove(variantId);
    } else {
      line.quantity = qty.clamp(1, line.maxQuantity < 1 ? 1 : line.maxQuantity);
    }
    _save();
  }

  void increment(int variantId) {
    final line = _lines[variantId];
    if (line != null && line.quantity < line.maxQuantity) setQuantity(variantId, line.quantity + 1);
  }

  void decrement(int variantId) {
    final line = _lines[variantId];
    if (line != null) setQuantity(variantId, line.quantity - 1);
  }

  void setCoupon(String? code) {
    couponCode = (code == null || code.trim().isEmpty) ? null : code.trim().toUpperCase();
    _save();
  }

  void clear() {
    _lines.clear();
    couponCode = null;
    _save();
  }

  /// Drop the cart when the shopper moves to another city (prices and stock are per city).
  void ensureCity(int newCityId) {
    if (cityId != null && cityId != newCityId) {
      clear();
    }
    cityId = newCityId;
  }

  void _save() {
    _prefs.setString(_key, jsonEncode({'city_id': cityId, 'coupon': couponCode, 'lines': _lines.values.map((l) => l.toJson()).toList()}));
    notifyListeners();
  }

  void _load() {
    final raw = _prefs.getString(_key);
    if (raw == null) return;
    try {
      final j = jsonDecode(raw) as Map<String, dynamic>;
      cityId = j['city_id'] as int?;
      couponCode = j['coupon'] as String?;
      for (final l in (j['lines'] as List? ?? [])) {
        final line = CartLine.fromJson(l as Map<String, dynamic>);
        if (line.quantity > 0) _lines[line.variantId] = line;
      }
    } catch (_) {
      _prefs.remove(_key);
    }
  }
}

/// Order numbers placed from (or added to) this device, newest first, plus the
/// last delivery details so checkout can be pre-filled.
class OrdersState extends ChangeNotifier {
  OrdersState(this._prefs) {
    orderNumbers = _prefs.getStringList(_key) ?? [];
  }

  final SharedPreferences _prefs;
  static const _key = 'orders_v1';
  static const _addressKey = 'last_address_v1';

  List<String> orderNumbers = [];

  void add(String orderNumber) {
    orderNumbers.remove(orderNumber);
    orderNumbers.insert(0, orderNumber);
    _prefs.setStringList(_key, orderNumbers);
    notifyListeners();
  }

  void remove(String orderNumber) {
    orderNumbers.remove(orderNumber);
    _prefs.setStringList(_key, orderNumbers);
    notifyListeners();
  }

  Map<String, dynamic> get lastAddress {
    final raw = _prefs.getString(_addressKey);
    if (raw == null) return {};
    try {
      return jsonDecode(raw) as Map<String, dynamic>;
    } catch (_) {
      return {};
    }
  }

  void saveAddress(Map<String, dynamic> address) {
    _prefs.setString(_addressKey, jsonEncode(address));
  }
}
