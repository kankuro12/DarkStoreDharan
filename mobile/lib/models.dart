double _d(dynamic v) {
  if (v == null) return 0;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? 0;
}

int _i(dynamic v) {
  if (v == null) return 0;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? 0;
}

class DeliveryZone {
  final int id;
  final String name;
  final double deliveryFee;
  final int? estimatedMinutes;

  DeliveryZone({required this.id, required this.name, required this.deliveryFee, this.estimatedMinutes});

  factory DeliveryZone.fromJson(Map<String, dynamic> j) => DeliveryZone(
    id: _i(j['id']),
    name: j['name']?.toString() ?? '',
    deliveryFee: _d(j['delivery_fee']),
    estimatedMinutes: j['estimated_minutes'] == null ? null : _i(j['estimated_minutes']),
  );
}

class PromoBanner {
  final String imageUrl;
  final String? linkUrl;

  PromoBanner({required this.imageUrl, this.linkUrl});

  factory PromoBanner.fromJson(Map<String, dynamic> j) => PromoBanner(
    imageUrl: j['image_url']?.toString() ?? '',
    linkUrl: (j['link_url']?.toString().isEmpty ?? true) ? null : j['link_url'].toString(),
  );
}

class City {
  final int id;
  final String name;
  final String? province;
  final bool codEnabled;
  final double defaultDeliveryFee;
  final double freeDeliveryMinimum;
  final int estimatedMinutes;
  final List<DeliveryZone> zones;
  final List<PromoBanner> banners;

  City({
    required this.id,
    required this.name,
    this.province,
    required this.codEnabled,
    required this.defaultDeliveryFee,
    required this.freeDeliveryMinimum,
    required this.estimatedMinutes,
    required this.zones,
    this.banners = const [],
  });

  factory City.fromJson(Map<String, dynamic> j) => City(
    id: _i(j['id']),
    name: j['name']?.toString() ?? '',
    province: j['province']?.toString(),
    codEnabled: j['cod_enabled'] == true || j['cod_enabled'] == 1,
    defaultDeliveryFee: _d(j['default_delivery_fee']),
    freeDeliveryMinimum: _d(j['free_delivery_minimum']),
    estimatedMinutes: _i(j['estimated_delivery_minutes'] ?? 30),
    zones: ((j['zones'] as List?) ?? []).whereType<Map<String, dynamic>>().map(DeliveryZone.fromJson).toList(),
    banners: ((j['banners'] as List?) ?? [])
        .whereType<Map<String, dynamic>>()
        .map(PromoBanner.fromJson)
        .where((b) => b.imageUrl.isNotEmpty)
        .toList(),
  );
}

class Category {
  final int id;
  final int? parentId;
  final String name;
  final String? image;
  final int sortOrder;

  Category({required this.id, this.parentId, required this.name, this.image, required this.sortOrder});

  factory Category.fromJson(Map<String, dynamic> j) => Category(
    id: _i(j['id']),
    parentId: j['parent_id'] == null ? null : _i(j['parent_id']),
    name: j['name']?.toString() ?? '',
    image: j['image']?.toString(),
    sortOrder: _i(j['sort_order']),
  );
}

class Variant {
  final int id;
  final String sku;
  final String name;
  final double price;
  final double regularPrice;
  final bool isSale;
  final int availableStock;
  final bool isAvailable;

  Variant({
    required this.id,
    required this.sku,
    required this.name,
    required this.price,
    required this.regularPrice,
    required this.isSale,
    required this.availableStock,
    required this.isAvailable,
  });

  factory Variant.fromJson(Map<String, dynamic> j) => Variant(
    id: _i(j['id']),
    sku: j['sku']?.toString() ?? '',
    name: j['name']?.toString() ?? '',
    price: _d(j['price']),
    regularPrice: _d(j['regular_price'] ?? j['price']),
    isSale: j['is_sale'] == true,
    availableStock: _i(j['available_stock']),
    isAvailable: j['is_available'] == true,
  );

  /// Most a shopper can put in the cart: the API caps a line at 50.
  int get maxQuantity => availableStock.clamp(0, 50);
}

class Product {
  final int id;
  final String name;
  final String slug;
  final String? image;
  final List<String> gallery;
  final String? description;
  final int? categoryId;
  final String? categoryName;
  final String? brandName;
  final bool isAvailable;
  final int estimatedMinutes;
  final List<Variant> variants;

  Product({
    required this.id,
    required this.name,
    required this.slug,
    this.image,
    this.gallery = const [],
    this.description,
    this.categoryId,
    this.categoryName,
    this.brandName,
    required this.isAvailable,
    required this.estimatedMinutes,
    required this.variants,
  });

  factory Product.fromJson(Map<String, dynamic> j) {
    final cat = j['category'] as Map<String, dynamic>?;
    final brand = j['brand'] as Map<String, dynamic>?;
    return Product(
      id: _i(j['id']),
      name: j['name']?.toString() ?? '',
      slug: j['slug']?.toString() ?? '',
      image: j['image']?.toString(),
      gallery: ((j['gallery_images'] as List?) ?? []).map((e) => e.toString()).toList(),
      description: j['description']?.toString(),
      categoryId: cat == null ? null : _i(cat['id']),
      categoryName: cat?['name']?.toString(),
      brandName: brand?['name']?.toString(),
      isAvailable: j['is_available'] == true,
      estimatedMinutes: _i(j['estimated_minutes'] ?? 30),
      variants: ((j['variants'] as List?) ?? []).whereType<Map<String, dynamic>>().map(Variant.fromJson).toList(),
    );
  }

  Variant? get primaryVariant {
    if (variants.isEmpty) return null;
    return variants.firstWhere((v) => v.isAvailable, orElse: () => variants.first);
  }
}

/// One cart line. Snapshots enough product data to render the cart offline;
/// the server re-prices everything at checkout.
class CartLine {
  final int variantId;
  final int productId;
  final String productName;
  final String variantName;
  final String? image;
  final double price;
  final int maxQuantity;
  int quantity;

  CartLine({
    required this.variantId,
    required this.productId,
    required this.productName,
    required this.variantName,
    this.image,
    required this.price,
    required this.maxQuantity,
    required this.quantity,
  });

  Map<String, dynamic> toJson() => {
    'variant_id': variantId,
    'product_id': productId,
    'product_name': productName,
    'variant_name': variantName,
    'image': image,
    'price': price,
    'max_quantity': maxQuantity,
    'quantity': quantity,
  };

  factory CartLine.fromJson(Map<String, dynamic> j) => CartLine(
    variantId: _i(j['variant_id']),
    productId: _i(j['product_id']),
    productName: j['product_name']?.toString() ?? '',
    variantName: j['variant_name']?.toString() ?? '',
    image: j['image']?.toString(),
    price: _d(j['price']),
    maxQuantity: _i(j['max_quantity'] ?? 50),
    quantity: _i(j['quantity']),
  );
}

class CheckoutQuote {
  final bool valid;
  final List<QuoteItem> items;
  final double subtotal;
  final double discount;
  final double deliveryFee;
  final double total;
  final String estimatedDelivery;
  final bool codAvailable;
  final List<String> codDisabledReasons;

  /// Post-payment mode (set by admin): the order is placed first and paid afterwards by QR / bank transfer.
  final bool postpayment;

  /// 'area' (fee from the delivery area) or 'weight' (fee from cart weight slabs), set system-wide by admin.
  final String deliveryChargeMode;
  final double? cartWeightKg;

  /// null when the server is too old to report it; '' when the coupon was rejected.
  final String? couponCode;
  final bool serverReportsCoupon;

  CheckoutQuote({
    required this.valid,
    required this.items,
    required this.subtotal,
    required this.discount,
    required this.deliveryFee,
    required this.total,
    required this.estimatedDelivery,
    required this.codAvailable,
    required this.codDisabledReasons,
    this.postpayment = false,
    this.deliveryChargeMode = 'area',
    this.cartWeightKg,
    required this.couponCode,
    required this.serverReportsCoupon,
  });

  factory CheckoutQuote.fromJson(Map<String, dynamic> j) {
    final pm = (j['payment_methods'] as Map<String, dynamic>?) ?? {};
    return CheckoutQuote(
      valid: j['valid'] == true,
      items: ((j['items'] as List?) ?? []).whereType<Map<String, dynamic>>().map(QuoteItem.fromJson).toList(),
      subtotal: _d(j['subtotal']),
      discount: _d(j['discount']),
      deliveryFee: _d(j['delivery_fee']),
      total: _d(j['total']),
      estimatedDelivery: j['estimated_delivery']?.toString() ?? '',
      codAvailable: pm['cod'] == true,
      codDisabledReasons: ((pm['cod_disabled_reasons'] as List?) ?? []).map((e) => e.toString()).toList(),
      postpayment: pm['postpayment'] == true || j['payment_mode'] == 'postpayment',
      deliveryChargeMode: j['delivery_charge_mode']?.toString() == 'weight' ? 'weight' : 'area',
      cartWeightKg: j['cart_weight_kg'] == null ? null : _d(j['cart_weight_kg']),
      couponCode: j.containsKey('coupon_code') ? (j['coupon_code']?.toString() ?? '') : null,
      serverReportsCoupon: j.containsKey('coupon_code'),
    );
  }

  bool get isWeightBased => deliveryChargeMode == 'weight';

  /// The order can be placed: pay-after-ordering in post-payment mode, otherwise cash on delivery.
  bool get canPlace => postpayment || codAvailable;

  String get paymentMethod => postpayment ? 'manual_transfer' : 'cod';
}

class QuoteItem {
  final int variantId;
  final String name;
  final int quantity;
  final bool available;
  final int availableQuantity;
  final double price;
  final double total;

  QuoteItem({
    required this.variantId,
    required this.name,
    required this.quantity,
    required this.available,
    required this.availableQuantity,
    required this.price,
    required this.total,
  });

  factory QuoteItem.fromJson(Map<String, dynamic> j) => QuoteItem(
    variantId: _i(j['variant_id']),
    name: j['name']?.toString() ?? '',
    quantity: _i(j['quantity']),
    available: j['available'] == true,
    availableQuantity: _i(j['available_quantity']),
    price: _d(j['price']),
    total: _d(j['total']),
  );
}

class OrderItem {
  final String productName;
  final int quantity;
  final double unitPrice;
  final double total;

  OrderItem({required this.productName, required this.quantity, required this.unitPrice, required this.total});

  factory OrderItem.fromJson(Map<String, dynamic> j) => OrderItem(
    productName: j['product_name']?.toString() ?? '',
    quantity: _i(j['quantity']),
    unitPrice: _d(j['unit_price']),
    total: _d(j['total']),
  );
}

class Rider {
  final String name;
  final String? phone;

  Rider({required this.name, this.phone});

  static Rider? fromJson(dynamic j) {
    if (j is! Map<String, dynamic>) return null;
    return Rider(name: j['name']?.toString() ?? 'Rider', phone: j['phone']?.toString());
  }
}

class OrderDetail {
  final String orderNumber;
  final String? city;
  final double subtotal;
  final double discount;
  final double deliveryFee;
  final double grandTotal;
  final String paymentMethod;
  final String orderStatus;
  final String paymentStatus;
  final String deliveryStatus;
  final DateTime? placedAt;
  final String? addressName;
  final String? addressPhone;
  final String? addressText;
  final List<OrderItem> items;
  final Rider? rider;

  /// Where to pay a post-payment order; null when nothing is owed by QR / bank transfer.
  final PaymentInstructions? paymentInstructions;

  OrderDetail({
    required this.orderNumber,
    this.city,
    required this.subtotal,
    required this.discount,
    required this.deliveryFee,
    required this.grandTotal,
    required this.paymentMethod,
    required this.orderStatus,
    required this.paymentStatus,
    required this.deliveryStatus,
    this.placedAt,
    this.addressName,
    this.addressPhone,
    this.addressText,
    required this.items,
    this.rider,
    this.paymentInstructions,
  });

  factory OrderDetail.fromJson(Map<String, dynamic> j) {
    final addr = j['address'] as Map<String, dynamic>?;
    return OrderDetail(
      orderNumber: j['order_number']?.toString() ?? '',
      city: j['city']?.toString(),
      subtotal: _d(j['subtotal']),
      discount: _d(j['discount']),
      deliveryFee: _d(j['delivery_fee']),
      grandTotal: _d(j['grand_total']),
      paymentMethod: j['payment_method']?.toString() ?? '',
      orderStatus: j['order_status']?.toString() ?? '',
      paymentStatus: j['payment_status']?.toString() ?? '',
      deliveryStatus: j['delivery_status']?.toString() ?? '',
      placedAt: DateTime.tryParse(j['placed_at']?.toString() ?? '')?.toLocal(),
      addressName: addr?['full_name']?.toString(),
      addressPhone: addr?['phone']?.toString(),
      addressText: addr?['formatted']?.toString(),
      items: ((j['items'] as List?) ?? []).whereType<Map<String, dynamic>>().map(OrderItem.fromJson).toList(),
      rider: Rider.fromJson(j['rider']),
      paymentInstructions: PaymentInstructions.fromJson(j['payment_instructions']),
    );
  }

  /// A post-payment order held until staff verify the customer's QR / bank transfer.
  bool get awaitingPayment => paymentInstructions != null && orderStatus == 'pending';

  String get paymentMethodLabel => switch (paymentMethod) {
    'cod' => 'Cash on delivery',
    'manual_transfer' => 'QR / bank transfer',
    _ => paymentMethod.toUpperCase(),
  };

  bool get isClosed => const ['delivered', 'cancelled', 'returned'].contains(orderStatus);

  bool get canCancel => !const ['dispatched', 'delivered', 'cancelled', 'returned'].contains(orderStatus);
}

class TimelineEntry {
  final String status;
  final String? reason;
  final DateTime? at;

  TimelineEntry({required this.status, this.reason, this.at});

  factory TimelineEntry.fromJson(Map<String, dynamic> j) => TimelineEntry(
    status: j['status']?.toString() ?? '',
    reason: j['reason']?.toString(),
    at: DateTime.tryParse(j['timestamp']?.toString() ?? '')?.toLocal(),
  );
}

class OrderTracking {
  final String orderStatus;
  final String orderStatusLabel;
  final String deliveryStatusLabel;
  final Map<String, bool> steps;
  final int estimatedMinutes;
  final Rider? rider;
  final List<TimelineEntry> timeline;

  OrderTracking({
    required this.orderStatus,
    required this.orderStatusLabel,
    required this.deliveryStatusLabel,
    required this.steps,
    required this.estimatedMinutes,
    this.rider,
    required this.timeline,
  });

  factory OrderTracking.fromJson(Map<String, dynamic> j) => OrderTracking(
    orderStatus: j['order_status']?.toString() ?? '',
    orderStatusLabel: j['order_status_label']?.toString() ?? '',
    deliveryStatusLabel: j['delivery_status_label']?.toString() ?? '',
    steps: ((j['steps'] as Map?) ?? {}).map((k, v) => MapEntry(k.toString(), v == true)),
    estimatedMinutes: _i(j['estimated_minutes'] ?? 45),
    rider: Rider.fromJson(j['rider']),
    timeline: ((j['timeline'] as List?) ?? []).whereType<Map<String, dynamic>>().map(TimelineEntry.fromJson).toList(),
  );
}

class PlacedOrder {
  final String orderNumber;
  final double grandTotal;

  PlacedOrder({required this.orderNumber, required this.grandTotal});
}

/// Post-payment: pay [amount] into one of [accounts], writing [reference] (the order number) in the remarks.
class PaymentInstructions {
  final String reference;
  final double amount;
  final String note;
  final List<PaymentAccountInfo> accounts;

  PaymentInstructions({required this.reference, required this.amount, required this.note, required this.accounts});

  static PaymentInstructions? fromJson(dynamic j) {
    if (j is! Map<String, dynamic>) return null;
    return PaymentInstructions(
      reference: j['reference']?.toString() ?? '',
      amount: _d(j['amount']),
      note: j['note']?.toString() ?? '',
      accounts: ((j['accounts'] as List?) ?? []).whereType<Map<String, dynamic>>().map(PaymentAccountInfo.fromJson).toList(),
    );
  }
}

class PaymentAccountInfo {
  final String title;
  final String? qrImageUrl;
  final String? bankName;
  final String? accountName;
  final String? accountNumber;
  final String? branch;
  final String? instructions;

  PaymentAccountInfo({
    required this.title,
    this.qrImageUrl,
    this.bankName,
    this.accountName,
    this.accountNumber,
    this.branch,
    this.instructions,
  });

  static String? _s(dynamic v) {
    final s = v?.toString().trim();
    return (s == null || s.isEmpty) ? null : s;
  }

  factory PaymentAccountInfo.fromJson(Map<String, dynamic> j) => PaymentAccountInfo(
    title: j['title']?.toString() ?? '',
    qrImageUrl: _s(j['qr_image_url']),
    bankName: _s(j['bank_name']),
    accountName: _s(j['account_name']),
    accountNumber: _s(j['account_number']),
    branch: _s(j['branch']),
    instructions: _s(j['instructions']),
  );
}
