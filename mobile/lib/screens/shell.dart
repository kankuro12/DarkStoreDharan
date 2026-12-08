import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../state.dart';
import 'home_screen.dart';
import 'more_screen.dart';
import 'orders_screen.dart';

class Shell extends StatefulWidget {
  const Shell({super.key});

  static void goToOrders(BuildContext context) => context.findAncestorStateOfType<_ShellState>()?._select(1);

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int _index = 0;

  void _select(int i) => setState(() => _index = i);

  @override
  Widget build(BuildContext context) {
    final orderCount = context.watch<OrdersState>().orderNumbers.length;
    return Scaffold(
      body: IndexedStack(index: _index, children: const [HomeScreen(), OrdersScreen(), MoreScreen()]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: _select,
        height: 66,
        destinations: [
          const NavigationDestination(icon: Icon(Icons.storefront_outlined), selectedIcon: Icon(Icons.storefront), label: 'Shop'),
          NavigationDestination(
            icon: Badge(isLabelVisible: orderCount > 0, label: Text('$orderCount'), child: const Icon(Icons.receipt_long_outlined)),
            selectedIcon: const Icon(Icons.receipt_long),
            label: 'Orders',
          ),
          const NavigationDestination(icon: Icon(Icons.menu_rounded), label: 'More'),
        ],
      ),
    );
  }
}
