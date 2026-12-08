import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'models.dart';

class ApiException implements Exception {
  final String message;
  final int? statusCode;

  /// Laravel validation errors keyed by field, e.g. `items.0.variant_id`.
  final Map<String, List<String>> fieldErrors;

  /// Machine-readable reason from the server, e.g. `not_approved`.
  final String? code;

  ApiException(this.message, [this.statusCode, this.fieldErrors = const {}, this.code]);

  /// The first error for a form field, e.g. `variants.0.sku`.
  String? fieldError(String field) {
    final list = fieldErrors[field];
    return list == null || list.isEmpty ? null : list.first;
  }

  @override
  String toString() => message;
}

/// Thin client over the Laravel `/api` routes (routes/api.php).
class Api {
  Api({http.Client? client}) : _client = client ?? http.Client();

  final http.Client _client;
  static const _timeout = Duration(seconds: 25);
  static const _headers = {'Accept': 'application/json', 'Content-Type': 'application/json'};

  Uri _uri(String path, [Map<String, String>? query]) {
    final uri = Uri.parse('${AppConfig.apiBase}/api$path');
    return query == null || query.isEmpty ? uri : uri.replace(queryParameters: query);
  }

  Future<Map<String, dynamic>> _send(Future<http.Response> Function() request) async {
    final http.Response res;
    try {
      res = await request().timeout(_timeout);
    } on SocketException {
      throw ApiException('No internet connection. Check your network and try again.');
    } on TimeoutException {
      throw ApiException('The server took too long to respond. Please try again.');
    } on http.ClientException {
      throw ApiException('Could not reach the store. Please try again.');
    }

    Map<String, dynamic> body = {};
    try {
      final decoded = jsonDecode(utf8.decode(res.bodyBytes));
      if (decoded is Map<String, dynamic>) body = decoded;
    } catch (_) {
      // Non-JSON (e.g. an HTML error page) — fall through to the status check.
    }

    if (res.statusCode >= 400 || body['success'] == false) {
      final errors = body['errors'];
      throw ApiException(
        _errorMessage(body, res.statusCode),
        res.statusCode,
        errors is Map
            ? {
                for (final e in errors.entries)
                  e.key.toString(): [
                    for (final m in (e.value is List ? e.value as List : [e.value])) m.toString(),
                  ],
              }
            : const {},
        body['code']?.toString(),
      );
    }
    return body;
  }

  String _errorMessage(Map<String, dynamic> body, int status) {
    final errors = body['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return first.first.toString();
      return first.toString();
    }
    final message = body['message']?.toString();
    if (message != null && message.isNotEmpty) return message;
    if (status == 404) return 'Not found.';
    if (status == 429) return 'Too many attempts. Please wait a minute and try again.';
    return 'Something went wrong (error $status). Please try again.';
  }

  Future<Map<String, dynamic>> _get(String path, [Map<String, String>? query]) =>
      _send(() => _client.get(_uri(path, query), headers: _headers));

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> data) =>
      _send(() => _client.post(_uri(path), headers: _headers, body: jsonEncode(data)));

  /// Signed-in JSON call used by the vendor and rider apps.
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    Map<String, String>? query,
    String? token,
  }) {
    final headers = {..._headers, if (token != null) 'Authorization': 'Bearer $token'};
    final uri = _uri(path, query);
    return _send(() => switch (method) {
      'GET' => _client.get(uri, headers: headers),
      'POST' => _client.post(uri, headers: headers, body: jsonEncode(body ?? const {})),
      'PUT' => _client.put(uri, headers: headers, body: jsonEncode(body ?? const {})),
      _ => throw ArgumentError('Unsupported method $method'),
    });
  }

  /// Signed-in multipart upload (document photos). [files] maps field name to a local file path.
  Future<Map<String, dynamic>> upload(String path, {required Map<String, String> fields, required Map<String, String> files, String? token}) {
    return _send(() async {
      final req = http.MultipartRequest('POST', _uri(path))
        ..headers.addAll({'Accept': 'application/json', if (token != null) 'Authorization': 'Bearer $token'})
        ..fields.addAll(fields);
      for (final f in files.entries) {
        req.files.add(await http.MultipartFile.fromPath(f.key, f.value));
      }
      // Uploads over mobile data can be slow; give them longer than normal calls.
      return http.Response.fromStream(await _client.send(req).timeout(const Duration(seconds: 90)));
    });
  }

  String url(String path) => _uri(path).toString();

  // ---- Catalog ----

  Future<List<City>> cities() async {
    final body = await _get('/cities');
    return ((body['cities'] as List?) ?? []).whereType<Map<String, dynamic>>().map(City.fromJson).toList();
  }

  Future<List<Category>> categories() async {
    final body = await _get('/categories');
    final list = ((body['categories'] as List?) ?? []).whereType<Map<String, dynamic>>().map(Category.fromJson).toList();
    list.sort((a, b) => a.sortOrder.compareTo(b.sortOrder));
    return list;
  }

  Future<List<Product>> products({required int cityId, int? categoryId, String? query}) async {
    final body = await _get('/products', {
      'city_id': '$cityId',
      if (categoryId != null) 'category_id': '$categoryId',
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
    });
    final data = (body['data'] as Map<String, dynamic>?) ?? {};
    return ((data['products'] as List?) ?? []).whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
  }

  Future<Product> product(String slug, int cityId) async {
    final body = await _get('/products/${Uri.encodeComponent(slug)}', {'city_id': '$cityId'});
    return Product.fromJson(body['product'] as Map<String, dynamic>);
  }

  // ---- Checkout ----

  Future<CheckoutQuote> quote({required int cityId, required List<CartLine> lines, String? couponCode}) async {
    final body = await _post('/checkout/validate', {
      'city_id': cityId,
      'items': [
        for (final l in lines) {'variant_id': l.variantId, 'quantity': l.quantity},
      ],
      if (couponCode != null && couponCode.isNotEmpty) 'coupon_code': couponCode,
    });
    return CheckoutQuote.fromJson(body);
  }

  Future<PlacedOrder> placeOrder({
    required int cityId,
    required List<CartLine> lines,
    required Map<String, dynamic> address,
    required String paymentMethod,
    String? couponCode,
    String? notes,
  }) async {
    final body = await _post('/orders', {
      'city_id': cityId,
      'items': [
        for (final l in lines) {'variant_id': l.variantId, 'quantity': l.quantity},
      ],
      'address': address,
      'payment_method': paymentMethod,
      if (couponCode != null && couponCode.isNotEmpty) 'coupon_code': couponCode,
      if (notes != null && notes.isNotEmpty) 'notes': notes,
    });
    final order = body['order'] as Map<String, dynamic>;
    return PlacedOrder(orderNumber: order['order_number'].toString(), grandTotal: (order['grand_total'] as num?)?.toDouble() ?? 0);
  }

  // ---- Orders ----

  Future<OrderDetail> order(String orderNumber) async {
    final body = await _get('/orders/${Uri.encodeComponent(orderNumber)}');
    return OrderDetail.fromJson(body['order'] as Map<String, dynamic>);
  }

  Future<OrderTracking> tracking(String orderNumber) async {
    final body = await _get('/orders/${Uri.encodeComponent(orderNumber)}/tracking');
    return OrderTracking.fromJson(body['tracking'] as Map<String, dynamic>);
  }

  Future<String> cancelOrder(String orderNumber, {String? reason}) async {
    final body = await _post('/orders/${Uri.encodeComponent(orderNumber)}/cancel', {
      'reason': (reason == null || reason.isEmpty) ? 'Cancelled by customer from app' : reason,
    });
    return body['message']?.toString() ?? 'Order cancelled.';
  }
}
