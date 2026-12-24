import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final _controller = TextEditingController();
  Timer? _debounce;
  List<Product>? _results;
  bool _loading = false;
  String? _error;
  int _requestSeq = 0;

  @override
  void dispose() {
    _debounce?.cancel();
    _controller.dispose();
    super.dispose();
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () => _search(value));
    setState(() {});
  }

  Future<void> _search(String query) async {
    final q = query.trim();
    if (q.length < 2) {
      setState(() {
        _results = null;
        _error = null;
        _loading = false;
      });
      return;
    }
    final seq = ++_requestSeq;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final city = context.read<StoreState>().city!;
      final res = await context.read<Api>().products(cityId: city.id, query: q);
      if (!mounted || seq != _requestSeq) return;
      setState(() => _results = res);
    } catch (e) {
      if (!mounted || seq != _requestSeq) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted && seq == _requestSeq) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final store = context.watch<StoreState>();
    final suggestions = store.topCategories.where((c) => store.productCount(c.id) > 0).toList();

    Widget body;
    if (_error != null) {
      body = MessageView(
        icon: Icons.cloud_off_rounded,
        title: 'Search failed',
        message: _error,
        actionLabel: 'Retry',
        onAction: () => _search(_controller.text),
      );
    } else if (_results == null) {
      body = ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text('Browse categories', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final c in suggestions)
                ActionChip(
                  label: Text(c.name),
                  onPressed: () {
                    final items = store.productsInCategory(c.id);
                    setState(() {
                      _controller.text = c.name;
                      _results = items;
                    });
                  },
                ),
            ],
          ),
        ],
      );
    } else if (_results!.isEmpty) {
      body = MessageView(
        icon: Icons.search_off_rounded,
        title: 'No matches for "${_controller.text.trim()}"',
        message: 'Try a shorter word or a different keyword.',
      );
    } else {
      body = CustomScrollView(
        slivers: [
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 10),
              child: Text(
                '${_results!.length} results',
                style: const TextStyle(color: AppColors.inkMuted, fontWeight: FontWeight.w600),
              ),
            ),
          ),
          ProductGrid(products: _results!),
          const SliverToBoxAdapter(child: SizedBox(height: 100)),
        ],
      );
    }

    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: TextField(
          controller: _controller,
          autofocus: true,
          textInputAction: TextInputAction.search,
          onChanged: _onChanged,
          onSubmitted: _search,
          decoration: InputDecoration(
            hintText: 'Search products',
            filled: false,
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            suffixIcon: _controller.text.isEmpty
                ? null
                : IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () {
                      _controller.clear();
                      _onChanged('');
                    },
                  ),
          ),
        ),
        bottom: _loading ? const PreferredSize(preferredSize: Size.fromHeight(2), child: LinearProgressIndicator(minHeight: 2)) : null,
      ),
      body: Stack(
        children: [
          Positioned.fill(child: body),
          const Align(alignment: Alignment.bottomCenter, child: CartBar()),
        ],
      ),
    );
  }
}
