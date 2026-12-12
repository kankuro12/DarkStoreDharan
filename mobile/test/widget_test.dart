import 'package:darkstore/models.dart';
import 'package:darkstore/screens/cart_screen.dart';
import 'package:darkstore/state.dart';
import 'package:darkstore/theme.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

Product _product({int stock = 3}) => Product.fromJson({
  'id': 11,
  'name': 'Coca-Cola',
  'slug': 'coca-cola',
  'is_available': true,
  'estimated_minutes': 30,
  'category': {'id': 13, 'name': 'Drinks'},
  'variants': [
    {'id': 18, 'sku': 'COKE', 'name': '500ml', 'price': 85, 'regular_price': 100, 'is_sale': true, 'available_stock': stock, 'is_available': true},
  ],
});

void main() {
  test('rs() formats rupees with thousands separators', () {
    expect(rs(85), 'Rs 85');
    expect(rs(1000), 'Rs 1,000');
    expect(rs(123456.5), 'Rs 123,456.50');
  });

  test('product JSON parses variants and prices', () {
    final p = _product();
    expect(p.primaryVariant!.price, 85);
    expect(p.primaryVariant!.isSale, isTrue);
    expect(p.categoryId, 13);
  });

  test('checkout quote tells an old server (no coupon_code key) from a rejected coupon', () {
    final old = CheckoutQuote.fromJson({'valid': true, 'items': [], 'total': 10});
    final rejected = CheckoutQuote.fromJson({'valid': true, 'items': [], 'total': 10, 'coupon_code': null});
    expect(old.serverReportsCoupon, isFalse);
    expect(rejected.serverReportsCoupon, isTrue);
    expect(rejected.couponCode, '');
  });

  test('checkout quote reads the delivery charge mode and cart weight', () {
    final weight = CheckoutQuote.fromJson({'valid': true, 'items': [], 'delivery_charge_mode': 'weight', 'cart_weight_kg': 3.5});
    final area = CheckoutQuote.fromJson({'valid': true, 'items': [], 'delivery_charge_mode': 'area', 'cart_weight_kg': 3.5});
    final old = CheckoutQuote.fromJson({'valid': true, 'items': []});
    expect(weight.isWeightBased, isTrue);
    expect(weight.cartWeightKg, 3.5);
    expect(area.isWeightBased, isFalse);
    expect(old.isWeightBased, isFalse);
    expect(old.cartWeightKg, isNull);
    expect(formatKg(3), '3 kg');
    expect(formatKg(2.5), '2.5 kg');
    expect(formatKg(0.75), '0.75 kg');
  });

  test('post-payment quote and order instructions parse', () {
    final post = CheckoutQuote.fromJson({
      'valid': true,
      'items': [],
      'payment_mode': 'postpayment',
      'payment_methods': {'postpayment': true, 'cod': false},
    });
    final pre = CheckoutQuote.fromJson({
      'valid': true,
      'items': [],
      'payment_methods': {'cod': true},
    });
    expect(post.canPlace, isTrue);
    expect(post.paymentMethod, 'manual_transfer');
    expect(pre.paymentMethod, 'cod');

    final order = OrderDetail.fromJson({
      'order_number': 'ORD-1',
      'payment_method': 'manual_transfer',
      'order_status': 'pending',
      'items': [],
      'payment_instructions': {
        'reference': 'ORD-1',
        'amount': 520,
        'note': 'x',
        'accounts': [
          {'title': 'NIC Asia', 'account_number': '0123', 'qr_image_url': null, 'branch': ''},
        ],
      },
    });
    expect(order.paymentMethodLabel, 'QR / bank transfer');
    expect(order.awaitingPayment, isTrue); // held until staff verify the transfer
    expect(order.paymentInstructions!.reference, 'ORD-1');
    expect(order.paymentInstructions!.accounts.single.accountNumber, '0123');
    expect(order.paymentInstructions!.accounts.single.branch, isNull);
    expect(OrderDetail.fromJson({'order_number': 'ORD-2', 'payment_method': 'cod', 'items': []}).paymentInstructions, isNull);
    expect(OrderDetail.fromJson({'order_number': 'ORD-3', 'payment_method': 'cod', 'order_status': 'pending', 'items': []}).awaitingPayment, isFalse);
  });

  test('cart caps quantity at stock, persists, and empties on city switch', () async {
    SharedPreferences.setMockInitialValues({});
    final prefs = await SharedPreferences.getInstance();
    final cart = CartState(prefs);
    final p = _product(stock: 2);

    expect(cart.add(p, p.variants.first, 2), isTrue);
    expect(cart.add(p, p.variants.first, 2), isTrue);
    expect(cart.add(p, p.variants.first, 2), isFalse, reason: 'only 2 in stock');
    expect(cart.itemCount, 2);
    expect(cart.estimatedSubtotal, 170);

    final reloaded = CartState(prefs);
    expect(reloaded.itemCount, 2);

    reloaded.ensureCity(5);
    expect(reloaded.isEmpty, isTrue);
  });
}
