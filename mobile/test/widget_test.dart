import 'package:darkstore/models.dart';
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
