import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/key_value_store.dart';

/// The storefront's opening, 1.3 s, for the parts under it to read their
/// beats from: the cover settles, the buttons pop, the name and details
/// rise, the tabs and chips cascade, the dishes slide in and the basket bar
/// springs up. Without a scope (or once it has run) everything is in place.
class StoreMotion extends InheritedWidget {
  const StoreMotion({super.key, required this.intro, required this.scroll, required super.child});

  static const double seconds = 1.3;
  static const Duration duration = Duration(milliseconds: 1300);

  final Animation<double> intro;

  /// The page's scroll, for the cover's parallax and stretch.
  final ScrollController scroll;

  static StoreMotion? maybeOf(BuildContext context) => context.dependOnInheritedWidgetOfExactType<StoreMotion>();

  @override
  bool updateShouldNotify(StoreMotion oldWidget) => oldWidget.intro != intro || oldWidget.scroll != scroll;
}

/// One beat of the storefront's opening: [child] fades in and moves [dx]
/// (along the reading way) and [dy] points into place between [start] and
/// [end] seconds, eased, or with a spring when [spring] is set. With [pop]
/// it grows from nothing instead (a button, a seal, a "+").
class StoreBeat extends StatelessWidget {
  const StoreBeat({
    super.key,
    required this.start,
    required this.end,
    required this.child,
    this.dx = 0,
    this.dy = 0,
    this.spring = false,
    this.pop = false,
    this.bounce = 0.4,
  });

  final double start;
  final double end;
  final double dx;
  final double dy;
  final bool spring;
  final bool pop;
  final double bounce;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final intro = StoreMotion.maybeOf(context)?.intro;
    if (intro == null) return child;
    final dir = Motion.dir(context);
    return AnimatedBuilder(
      animation: intro,
      builder: (context, child) {
        final s = intro.value * StoreMotion.seconds;
        final v = spring || pop ? Motion.springIn(s, start, end, bounce: bounce) : Motion.span(s, start, end);
        final left = 1 - v;
        return Opacity(
          opacity: Motion.span(s, start, start + (pop ? 0.06 : 0.16), Curves.linear),
          child: Transform.translate(
            offset: Offset(dx * dir * left, dy * left),
            // Never quite zero, so a tap mid-opening still lands.
            child: Transform.scale(scale: pop ? math.max(0.01, v) : 1, child: child),
          ),
        );
      },
      child: child,
    );
  }
}

/// The restaurant's cover with the kit's scroll behaviour: it settles from
/// 1.1× as the page opens, scrolls away at half speed (parallax) and
/// stretches with an overscroll pull. [child] fills it.
class StoreCover extends StatelessWidget {
  const StoreCover({super.key, required this.height, required this.child});

  final double height;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final motion = StoreMotion.maybeOf(context);
    if (motion == null) return ClipRect(child: child);
    final scroll = motion.scroll;
    return AnimatedBuilder(
      animation: Listenable.merge([motion.intro, scroll]),
      builder: (context, child) {
        final s = motion.intro.value * StoreMotion.seconds;
        final zoom = Motion.lerp(1.1, 1, Motion.span(s, 0, 0.8));
        final offset = scroll.hasClients && scroll.positions.length == 1 ? scroll.position.pixels : 0.0;
        if (offset < 0) {
          // Pulled down past the top: the photo grows up from its foot to
          // fill the gap.
          return Transform.scale(
            scale: (height - offset) / height * zoom,
            alignment: Alignment.bottomCenter,
            child: child,
          );
        }
        return ClipRect(
          child: Transform.translate(
            offset: Offset(0, offset * 0.5),
            child: Transform.scale(scale: zoom, child: child),
          ),
        );
      },
      child: child,
    );
  }
}

/// The restaurants the customer saved, by slug, kept on the device.
final favouritesProvider = NotifierProvider<FavouritesController, Set<String>>(FavouritesController.new);

class FavouritesController extends Notifier<Set<String>> {
  static const key = '${StoreKeys.prefix}favourites';

  KeyValueStore get _store => ref.read(keyValueStoreProvider);

  @override
  Set<String> build() {
    unawaited(_load());
    return const {};
  }

  Future<void> _load() async {
    try {
      final raw = await _store.read(key);
      if (raw == null || !ref.mounted) return;
      final saved = jsonDecode(raw);
      if (saved is! List) return;
      state = {...state, for (final slug in saved) if (slug is String) slug};
    } on Object {
      // A damaged entry is simply forgotten.
    }
  }

  /// Saves [slug], or forgets it if it was saved.
  void toggle(String slug) {
    final next = {...state};
    if (!next.remove(slug)) next.add(slug);
    state = next;
    unawaited(_store.write(key, jsonEncode(next.toList())));
  }
}

/// The heart over a restaurant's cover: tap to save it. It fills with the
/// brand colour, grows and settles, and throws out a ring of dots.
class FavouriteHeart extends ConsumerStatefulWidget {
  const FavouriteHeart({super.key, required this.slug});

  final String slug;

  @override
  ConsumerState<FavouriteHeart> createState() => _FavouriteHeartState();
}

class _FavouriteHeartState extends ConsumerState<FavouriteHeart> with SingleTickerProviderStateMixin {
  late final AnimationController _beat = AnimationController(vsync: this, duration: const Duration(milliseconds: 620));

  @override
  void dispose() {
    _beat.dispose();
    super.dispose();
  }

  void _toggle(bool saved) {
    ref.read(favouritesProvider.notifier).toggle(widget.slug);
    if (!saved && !Motion.reduced(context)) unawaited(_beat.forward(from: 0));
  }

  @override
  Widget build(BuildContext context) {
    final saved = ref.watch(favouritesProvider.select((all) => all.contains(widget.slug)));
    final fresh = FreshStyle.of(context);
    final primary = Theme.of(context).colorScheme.primary;
    return AnimatedBuilder(
      animation: _beat,
      builder: (context, child) {
        final h = _beat.value;
        return CustomPaint(
          foregroundPainter: BurstPainter(progress: h, color: primary, from: 0.9, to: 1.7, dot: 3.2),
          child: Transform.scale(scale: 1 + 0.22 * math.sin(math.pi * h), child: child),
        );
      },
      child: RoundIconButton(
        icon: saved ? Icons.favorite_rounded : Icons.favorite_border_rounded,
        color: saved ? primary : fresh.ink,
        tooltip: saved ? 'customer.store.favourite_remove'.tr() : 'customer.store.favourite_add'.tr(),
        fill: fresh.card,
        shadow: true,
        onTap: () => _toggle(saved),
      ),
    );
  }
}

/// A "+" that turns a quarter each time it is tapped and hands its own
/// place on screen to [onTap], for the dish to fly from.
class SpinningPlus extends StatefulWidget {
  const SpinningPlus({super.key, required this.tooltip, required this.onTap, this.size = 32, this.buttonKey});

  final String tooltip;
  final ValueChanged<Rect?> onTap;
  final double size;

  /// On the button itself (tests tap it).
  final Key? buttonKey;

  @override
  State<SpinningPlus> createState() => _SpinningPlusState();
}

class _SpinningPlusState extends State<SpinningPlus> {
  double _turns = 0;

  @override
  Widget build(BuildContext context) {
    return AnimatedRotation(
      turns: _turns,
      duration: Motion.of(context, 380),
      curve: Motion.settle,
      child: PlusButton(
        key: widget.buttonKey,
        tooltip: widget.tooltip,
        size: widget.size,
        onTap: () {
          setState(() => _turns += 0.25);
          widget.onTap(ArcFlight.rectOf(context));
        },
      ),
    );
  }
}
