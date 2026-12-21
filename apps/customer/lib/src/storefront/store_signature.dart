import 'dart:async';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:ui_kit/ui_kit.dart';

import 'signature_photos.dart';
import 'store_motion.dart';

/// The signature pieces a storefront can open with, one per kind of
/// kitchen (the brand's `hero_motion`, chosen in the admin or guessed from
/// its name). Each is the brand's own food, painted and choreographed in the
/// spirit of the home's falling salad bowl.
enum SignatureKind {
  /// The burger builds itself: bun, lettuce, patty, cheese that drapes,
  /// tomato, and the sesame crown last, each layer landing with a squash.
  burger,

  /// A pizza tossed in spinning lands on its board, and a slice lifts out
  /// with strands of cheese still holding on.
  pizza,

  /// A hinoki board slides in, the pieces glide onto it in turn, the
  /// chopsticks come to rest last.
  sushi,

  /// The cup is set on its saucer, milk pours a heart into the crema, steam
  /// rises.
  coffee,

  /// A bowl filled ingredient by ingredient, finished with a drizzle that
  /// draws itself and a fall of sesame.
  bowl,

  /// A silver cloche lifts from the plate on a breath of steam and warm
  /// light. It suits any kitchen.
  cloche;

  /// The kind named [value], or null (none, or one this app does not know).
  static SignatureKind? parse(String? value) {
    for (final kind in values) {
      if (kind.name == value) return kind;
    }
    return null;
  }
}

/// The piece's timeline: a 2.2 s entrance, then a 6 s idle loop (steam,
/// sheen, a breath) while the store is open and the piece is on screen.
abstract final class SignatureTimeline {
  static const double seconds = 2.2;
  static const Duration duration = Duration(milliseconds: 2200);
  static const double loopSeconds = 6;
  static const Duration loop = Duration(seconds: 6);
}

/// The entrance and the idle loop, read together.
class SignatureClock {
  SignatureClock(this.intro, this.loop) : both = Listenable.merge([intro, loop]);

  final Animation<double> intro;
  final Animation<double> loop;
  final Listenable both;

  /// Seconds into the entrance.
  double get s => intro.value * SignatureTimeline.seconds;

  /// 0 during the entrance, easing to 1 as it ends: how much idle motion
  /// shows.
  double get idle => Motion.span(s, 1.7, SignatureTimeline.seconds, Curves.easeInOut);

  /// Seconds of ambient time: the entrance, then the loop on top of it.
  /// Anything read from it repeats every 6 s (or 3, 2, 1.5 s), so the loop
  /// wraps seamlessly.
  double get t => s + loop.value * SignatureTimeline.loopSeconds;

  /// A wave that is 0 at the start of each loop, [cycles] times per loop.
  double wave(int cycles, [double phase = 0]) =>
      math.sin(2 * math.pi * (loop.value * cycles + phase)) - math.sin(2 * math.pi * phase);
}

/// A storefront's signature motion piece, [size] wide and a little less
/// tall. It plays once as the store opens, then idles; under reduced
/// motion it is simply its last frame, and its loop pauses whenever the
/// page has scrolled it away.
class StoreSignature extends StatefulWidget {
  const StoreSignature({super.key, required this.kind, required this.size});

  final SignatureKind kind;
  final double size;

  /// The piece is drawn on a 200 × 170 stage, scaled to [size].
  static const double aspect = 170 / 200;

  @override
  State<StoreSignature> createState() => _StoreSignatureState();
}

class _StoreSignatureState extends State<StoreSignature> with TickerProviderStateMixin {
  late final AnimationController _intro = AnimationController(vsync: this, duration: SignatureTimeline.duration);
  late final AnimationController _loop = AnimationController(vsync: this, duration: SignatureTimeline.loop);
  late final SignatureClock _clock = SignatureClock(_intro, _loop);
  bool _decided = false;
  bool _still = false;

  // A piece built from photographs waits for them (briefly: past
  // [_photoWait] the painting stands in), so it never opens half painted.
  static const _photoWait = Duration(milliseconds: 600);
  bool _ready = false;
  SignaturePhotos? _photos;
  Timer? _waiting;
  bool _away = false;
  ScrollController? _scroll;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_decided) {
      _decided = true;
      _still = Motion.reduced(context);
      if (SignaturePhotos.has(widget.kind.name)) {
        _waiting = Timer(_photoWait, _start);
        unawaited(_withPhotos(DefaultAssetBundle.of(context)));
      } else {
        _start();
      }
    }
    final scroll = StoreMotion.maybeOf(context)?.scroll;
    if (!identical(scroll, _scroll)) {
      _scroll?.removeListener(_onScroll);
      _scroll = scroll?..addListener(_onScroll);
    }
  }

  Future<void> _withPhotos(AssetBundle bundle) async {
    final photos = await SignaturePhotos.load(widget.kind.name, bundle);
    if (!mounted || photos == null) return;
    setState(() => _photos = photos);
    _start();
  }

  void _start() {
    _waiting?.cancel();
    if (!mounted || _ready) return;
    setState(() => _ready = true);
    if (_still) {
      _intro.value = 1;
    } else {
      unawaited(_intro.forward().whenComplete(_idle));
    }
  }

  void _idle() {
    if (!mounted || _still || _away || _loop.isAnimating) return;
    unawaited(_loop.repeat());
  }

  /// Off screen, the loop stands still; it carries on from where it was
  /// when the piece comes back.
  void _onScroll() {
    final scroll = _scroll;
    if (scroll == null || !scroll.hasClients || scroll.positions.length != 1) return;
    final away = scroll.position.pixels > 420;
    if (away == _away) return;
    _away = away;
    if (away) {
      _loop.stop();
    } else if (_intro.isCompleted) {
      _idle();
    }
  }

  @override
  void dispose() {
    _waiting?.cancel();
    _scroll?.removeListener(_onScroll);
    _intro.dispose();
    _loop.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final palette = SignaturePalette(
      brand: theme.colorScheme.primary,
      page: FreshStyle.of(context).page,
      dark: theme.brightness == Brightness.dark,
    );
    final size = Size(widget.size, widget.size * StoreSignature.aspect);
    if (!_ready) return SizedBox.fromSize(size: size);
    return IgnorePointer(
      child: ExcludeSemantics(
        child: RepaintBoundary(
          child: CustomPaint(
            size: size,
            painter: SignaturePainter(
              kind: widget.kind,
              clock: _clock,
              palette: palette,
              dir: Motion.dir(context),
              photos: _photos,
            ),
          ),
        ),
      ),
    );
  }
}

/// The colours a piece takes from its page: the brand's, the page behind
/// it, and whether the page is dark.
@immutable
class SignaturePalette {
  const SignaturePalette({required this.brand, required this.page, required this.dark});

  final Color brand;
  final Color page;
  final bool dark;

  @override
  bool operator ==(Object other) =>
      other is SignaturePalette && other.brand == brand && other.page == page && other.dark == dark;

  @override
  int get hashCode => Object.hash(brand, page, dark);
}

/// Paints one frame of a piece from its clock: any frame can be drawn
/// directly, so the motion is the same on every device. Mirrored in
/// right-to-left layouts, so every path follows the reading way.
class SignaturePainter extends CustomPainter {
  SignaturePainter({required this.kind, required this.clock, required this.palette, required this.dir, this.photos})
    : super(repaint: clock.both);

  final SignatureKind kind;
  final SignatureClock clock;
  final SignaturePalette palette;
  final double dir;

  /// The piece's photographs, when it is built from them.
  final SignaturePhotos? photos;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    canvas
      ..save()
      ..scale(size.width / _Art.w);
    if (dir < 0) {
      canvas
        ..translate(_Art.w, 0)
        ..scale(-1, 1);
    }
    final art = _Art(canvas, clock, palette, photos)..stage();
    switch (kind) {
      case SignatureKind.burger:
        art.burger();
      case SignatureKind.pizza:
        art.pizza();
      case SignatureKind.sushi:
        art.sushi();
      case SignatureKind.coffee:
        art.coffee();
      case SignatureKind.bowl:
        art.bowl();
      case SignatureKind.cloche:
        art.cloche();
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(SignaturePainter oldDelegate) =>
      oldDelegate.kind != kind ||
      oldDelegate.palette != palette ||
      oldDelegate.dir != dir ||
      oldDelegate.clock != clock ||
      !identical(oldDelegate.photos, photos);
}

/// One frame of a piece, on a 200 × 170 stage whose floor is at y = 150.
class _Art {
  _Art(this.c, this.clock, this.palette, this.photos);

  static const double w = 200;
  static const double floor = 150;
  static const Color gold = AppPalette.gold;

  final Canvas c;
  final SignatureClock clock;
  final SignaturePalette palette;
  final SignaturePhotos? photos;

  double get s => clock.s;
  double get t => clock.t;
  double get idle => clock.idle;

  // ---------------------------------------------------------------- tools

  static Paint fill(Color color) => Paint()..color = color;

  static Paint linear(
    Rect r,
    List<Color> colors, {
    List<double>? stops,
    Alignment begin = Alignment.topCenter,
    Alignment end = Alignment.bottomCenter,
  }) => Paint()..shader = LinearGradient(begin: begin, end: end, colors: colors, stops: stops).createShader(r);

  static Paint radial(Offset at, double r, List<Color> colors, [List<double>? stops]) =>
      Paint()..shader = RadialGradient(colors: colors, stops: stops).createShader(Rect.fromCircle(center: at, radius: r));

  static Paint soft(Color color, double blur) => Paint()
    ..color = color
    ..maskFilter = MaskFilter.blur(BlurStyle.normal, blur);

  static Offset polar(double r, double a) => Offset(r * math.cos(a), r * math.sin(a));

  static Color shade(Color color, double amount) => Color.lerp(color, Colors.black, amount)!;

  static Color tint(Color color, double amount) => Color.lerp(color, Colors.white, amount)!;

  /// Draws [draw] at [alpha]: a layer only while it fades.
  void faded(double alpha, void Function() draw) {
    if (alpha <= 0) return;
    if (alpha >= 1) {
      draw();
      return;
    }
    c.saveLayer(const Rect.fromLTWH(-40, -200, 280, 400), Paint()..color = Colors.black.withValues(alpha: alpha));
    draw();
    c.restore();
  }

  /// [draw] falls from [height] above its rest with gravity between
  /// [start] and [start] + [fall], fading in, and lands with a squash that
  /// rings out around its foot at [foot].
  void drop(double start, void Function() draw, {double height = 150, double fall = 0.34, double foot = floor, double give = 0.12}) {
    if (s <= start) return;
    final q = Motion.span(s, start, start + fall, Curves.linear);
    final ring = Motion.ring(s - start - fall, freq: 3.2, decay: 9);
    c
      ..save()
      ..translate(w / 2, foot - height * (1 - q * q))
      ..scale(1 + give * 0.6 * ring, 1 - give * ring)
      ..translate(-w / 2, -foot);
    faded(Motion.span(s, start, start + fall * 0.4, Curves.linear), draw);
    c.restore();
  }

  /// [image] drawn into [dst]; with [tint], its silhouette in that colour
  /// (the thickness under a pie or a board).
  void photo(ui.Image image, Rect dst, {Color? tint}) => c.drawImageRect(
    image,
    Rect.fromLTWH(0, 0, image.width.toDouble(), image.height.toDouble()),
    dst,
    Paint()
      ..filterQuality = FilterQuality.medium
      ..colorFilter = tint == null ? null : ColorFilter.mode(tint, BlendMode.srcATop),
  );

  /// The cut-outs called [names], in order, when the piece has every one.
  List<ui.Image>? cutouts(List<String> names) {
    final set = photos;
    if (set == null) return null;
    final images = <ui.Image>[];
    for (final name in names) {
      final image = set[name];
      if (image == null) return null;
      images.add(image);
    }
    return images;
  }

  /// Where [image] stands [width] wide, centred on [x], its foot at [foot].
  static Rect standing(ui.Image image, double x, double foot, double width) {
    final height = width * image.height / image.width;
    return Rect.fromLTWH(x - width / 2, foot - height, width, height);
  }

  /// A soft contact shadow on the floor.
  void shadow(Offset at, double width, double height, double alpha, [double blur = 5]) {
    if (alpha <= 0) return;
    final color = palette.dark ? Colors.black : const Color(0xFF3A2618);
    c.drawOval(
      Rect.fromCenter(center: at, width: width, height: height),
      soft(color.withValues(alpha: (alpha * (palette.dark ? 1.4 : 1.0)).clamp(0.0, 1.0)), blur),
    );
  }

  /// The pool of light every piece stands in: the page itself, lifting the
  /// piece off the cover photo, with a breath of the brand's colour at its
  /// foot.
  void stage() {
    final a = Motion.span(s, 0, 0.7);
    if (a <= 0) return;
    const centre = Offset(100, 108);
    final page = palette.page;
    c
      ..drawCircle(
        centre,
        118,
        radial(centre, 118, [
          page.withValues(alpha: 0.62 * a),
          page.withValues(alpha: 0.3 * a),
          page.withValues(alpha: 0),
        ], const [0, 0.55, 1]),
      )
      ..drawOval(
        Rect.fromCenter(center: const Offset(100, 148), width: 190, height: 44),
        soft(palette.brand.withValues(alpha: (palette.dark ? 0.26 : 0.16) * a * (1 + 0.1 * clock.wave(1) * idle)), 16),
      );
  }

  /// Wisps of steam rising from [from], [count] lanes [spread] apart, each
  /// lane puffing every 3 s, at [strength].
  void steam(Offset from, {double spread = 14, double rise = 70, double strength = 1, int count = 3}) {
    if (strength <= 0) return;
    final tone = palette.dark ? Colors.white : const Color(0xFF8E7A68);
    for (var i = 0; i < count; i++) {
      final q = (t / 3 + i / count + 0.13 * i) % 1.0;
      final a = math.sin(math.pi * q) * strength;
      if (a <= 0.02) continue;
      final x0 = from.dx + (i - (count - 1) / 2) * spread;
      final bottom = from.dy - rise * 0.35 * q;
      final top = bottom - rise * (0.4 + 0.45 * q);
      final path = Path();
      const n = 14;
      for (var k = 0; k <= n; k++) {
        final f = k / n;
        final x = x0 + math.sin(f * 3.4 + t * 2.1 + i * 2.3) * (1.5 + 6 * f) * (0.6 + q);
        final y = Motion.lerp(bottom, top, f);
        if (k == 0) {
          path.moveTo(x, y);
        } else {
          path.lineTo(x, y);
        }
      }
      final band = Rect.fromLTRB(x0 - 20, top, x0 + 20, bottom);
      Paint stroke(Color color, double width, double alpha, double blur) => Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeJoin = StrokeJoin.round
        ..strokeWidth = width
        ..maskFilter = MaskFilter.blur(BlurStyle.normal, blur)
        ..shader = LinearGradient(
          begin: Alignment.bottomCenter,
          end: Alignment.topCenter,
          colors: [color.withValues(alpha: 0), color.withValues(alpha: alpha), color.withValues(alpha: 0)],
          stops: const [0, 0.35, 1],
        ).createShader(band);
      c
        ..drawPath(path, stroke(tone, 8, (palette.dark ? 0.14 : 0.16) * a, 4))
        ..drawPath(path, stroke(Colors.white, 2.6, (palette.dark ? 0.5 : 0.75) * a, 1.4));
    }
  }

  /// A four-point sparkle.
  void glint(Offset at, double r, double alpha) {
    if (alpha <= 0.02) return;
    final star = Path()
      ..moveTo(at.dx, at.dy - r)
      ..quadraticBezierTo(at.dx, at.dy, at.dx + r, at.dy)
      ..quadraticBezierTo(at.dx, at.dy, at.dx, at.dy + r)
      ..quadraticBezierTo(at.dx, at.dy, at.dx - r, at.dy)
      ..quadraticBezierTo(at.dx, at.dy, at.dx, at.dy - r)
      ..close();
    c
      ..drawCircle(at, r * 0.7, soft(tint(gold, 0.3).withValues(alpha: 0.5 * alpha), 3))
      ..drawPath(star, fill(tint(gold, 0.75).withValues(alpha: alpha)));
  }

  /// How bright a glint is: once at [first] seconds, then once a loop at
  /// [phase] (0–1) while idle.
  double twinkle(double first, double phase) {
    final once = math.sin(math.pi * Motion.span(s, first, first + 0.6, Curves.easeInOut));
    final loop = idle * math.pow(math.max(0.0, math.sin(2 * math.pi * (clock.loop.value + phase))), 12).toDouble();
    return math.max(once, loop);
  }

  /// A band of light across [shape] at [p] (0–1; nothing at 0 or 1).
  void sheen(Path shape, Rect box, double p, [double strength = 0.38]) {
    if (p <= 0 || p >= 1) return;
    final x = Motion.lerp(box.left - box.width * 0.4, box.right + box.width * 0.4, p);
    final band = Rect.fromLTRB(x - box.width * 0.22, box.top, x + box.width * 0.22, box.bottom);
    c
      ..save()
      ..clipPath(shape)
      ..drawRect(
        band,
        linear(
          band,
          [Colors.white.withValues(alpha: 0), Colors.white.withValues(alpha: strength), Colors.white.withValues(alpha: 0)],
          begin: Alignment.centerLeft,
          end: Alignment.centerRight,
        ),
      )
      ..restore();
  }

  /// The sheen's progress: once from [first] seconds, then early in every
  /// loop.
  double sheenAt(double first) {
    final once = Motion.span(s, first, first + 0.6, Motion.glide);
    if (once > 0 && once < 1) return once;
    return idle >= 1 ? Motion.span(clock.loop.value, 0.06, 0.24, Motion.glide) : 0.0;
  }

  // --------------------------------------------------------------- burger

  static const _burgerBeats = <double>[0.16, 0.36, 0.54, 0.72, 0.88, 1.06];
  static const _burgerFall = 0.34;

  /// The photographed layers, bottom to top, and where each stands: its
  /// width and its foot.
  static const _burgerPhotos = ['bottom', 'lettuce', 'patty', 'cheese', 'tomato', 'top'];
  static const _burgerStack = <(double, double)>[(118, 150), (132, 136), (114, 132), (130, 119), (110, 107), (120, 99)];

  static const _sesame = <(double, double, double)>[
    (68.0, 67.0, -0.5), (85.0, 59.0, 0.2), (103.0, 56.5, 0.6), (121.0, 61.0, -0.3), (138.0, 71.0, 0.4), (58.0, 81.0, 0.8), (78.0, 75.0, -0.2),
    (97.0, 69.0, 0.1), (116.0, 73.0, 0.7), (134.0, 84.0, -0.6), (89.0, 87.0, 0.3), (110.0, 86.0, -0.4), (150.0, 88.0, 0.2), (52.0, 91.0, -0.3),
    (70.0, 90.0, 0.5), (126.0, 94.0, -0.1),
  ];

  static final _patchar = () {
    final r = math.Random(5);
    return [
      for (var i = 0; i < 26; i++) (x: 42 + r.nextDouble() * 116, y: 111 + r.nextDouble() * 17, r: 0.6 + r.nextDouble() * 1.3, lit: r.nextBool()),
    ];
  }();

  void burger() {
    final lands = [for (final b in _burgerBeats) b + _burgerFall];
    final built = Motion.span(s, 0.2, 1.4);
    shadow(const Offset(100, 151), Motion.lerp(70, 132, built), 11, 0.34 * Motion.span(s, 0.12, 0.5));

    // Each landing presses the stack a little.
    var press = 0.0;
    for (var i = 1; i < lands.length; i++) {
      press += 0.022 * Motion.ring(s - lands[i], freq: 3, decay: 8);
    }
    final breathe = 0.005 * clock.wave(1) * idle;
    c
      ..save()
      ..translate(100, floor)
      ..scale(1 + press * 0.5 + breathe, 1 - press + breathe)
      ..translate(-100, -floor);

    final real = cutouts(_burgerPhotos);
    if (real != null) {
      // Photographed layers: each lands where the one below leaves off.
      for (final (i, (width, foot)) in _burgerStack.indexed) {
        final layer = real[i];
        drop(
          _burgerBeats[i],
          () => photo(layer, standing(layer, 100, foot, width)),
          fall: _burgerFall,
          foot: foot,
          give: i == 3 ? 0.2 : (i == 5 ? 0.14 : 0.12),
        );
      }
    } else {
      drop(_burgerBeats[0], _bunBottom, fall: _burgerFall);
      drop(_burgerBeats[1], _lettuce, fall: _burgerFall, foot: 137);
      drop(_burgerBeats[2], _patty, fall: _burgerFall, foot: 130);
      drop(_burgerBeats[3], () => _cheese(Motion.span(s, lands[3], lands[3] + 1.1, Curves.easeOutCubic)), fall: _burgerFall, foot: 110, give: 0.2);
      drop(_burgerBeats[4], _tomato, fall: _burgerFall, foot: 104);
      drop(_burgerBeats[5], _bunTop, fall: _burgerFall, foot: 100, give: 0.14);
    }
    c.restore();

    if (s > lands[5]) {
      if (real == null) sheen(_bunTopPath, const Rect.fromLTRB(36, 50, 164, 100), sheenAt(1.5));
      glint(const Offset(80, 60), 6, twinkle(1.62, 0.55));
      glint(const Offset(146, 80), 4, twinkle(1.8, 0.62));
    }
    steam(const Offset(100, 52), spread: 16, rise: 62, strength: Motion.span(s, 1.45, 2.1));
  }

  void _bunBottom() {
    final shape = RRect.fromLTRBAndCorners(
      41,
      134,
      159,
      150,
      topLeft: const Radius.circular(5),
      topRight: const Radius.circular(5),
      bottomLeft: const Radius.circular(11),
      bottomRight: const Radius.circular(11),
    );
    c
      ..drawRRect(
        shape,
        linear(shape.outerRect, const [Color(0xFFF3D193), Color(0xFFD9A055), Color(0xFFB4732F), Color(0xFF94571F)], stops: const [0, 0.22, 0.6, 1]),
      )
      ..drawRRect(
        shape,
        linear(
          shape.outerRect,
          [Colors.white.withValues(alpha: 0.18), Colors.white.withValues(alpha: 0), Colors.black.withValues(alpha: 0.12)],
          begin: Alignment.centerLeft,
          end: Alignment.centerRight,
        ),
      );
  }

  void _lettuce() {
    final path = Path()..moveTo(34, 131);
    path.quadraticBezierTo(100, 125, 166, 131);
    const bumps = 12;
    for (var i = bumps; i > 0; i--) {
      final x0 = 34 + 132 * i / bumps;
      final x1 = 34 + 132 * (i - 1) / bumps;
      final dip = 138.5 + (i.isEven ? 2.2 : -0.6);
      path.quadraticBezierTo((x0 + x1) / 2, dip + 2.5, x1, 135.5 + (i.isEven ? 0.5 : 1.5));
    }
    path.close();
    c.drawPath(path, linear(const Rect.fromLTRB(34, 125, 166, 141), const [Color(0xFFA6D45A), Color(0xFF6FAE38), Color(0xFF3F7D24)], stops: const [0, 0.45, 1]));
    final vein = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = 0.9
      ..color = const Color(0xFFD3EE95).withValues(alpha: 0.7);
    for (final x in const [52.0, 78.0, 104.0, 128.0, 150.0]) {
      c.drawPath(Path()..moveTo(x, 130)..quadraticBezierTo(x + 3, 134, x + 1, 138), vein);
    }
  }

  void _patty() {
    final shape = RRect.fromLTRBR(38, 108, 162, 130, const Radius.circular(10));
    c.drawRRect(shape, linear(shape.outerRect, const [Color(0xFF7A4528), Color(0xFF55291A), Color(0xFF3A1B10)], stops: const [0, 0.45, 1]));
    for (final p in _patchar) {
      c.drawCircle(Offset(p.x, p.y), p.r, fill(p.lit ? const Color(0xFF9A6040).withValues(alpha: 0.55) : const Color(0xFF241008).withValues(alpha: 0.6)));
    }
    // The seared top catches the light.
    c.drawOval(const Rect.fromLTRB(54, 109.5, 132, 114.5), soft(const Color(0xFFFFE2C4).withValues(alpha: 0.2), 2));
  }

  void _cheese(double drape) {
    final path = Path()
      ..moveTo(38, 103)
      ..lineTo(162, 103)
      ..quadraticBezierTo(164, 106, 161, 110);
    // Drips that lengthen as it melts: (x, length).
    const drips = <(double, double)>[(150.0, 9.0), (120.0, 13.0), (86.0, 8.0), (58.0, 12.0)];
    var x = 161.0;
    for (final (dx, len) in drips) {
      final l = 2 + len * drape;
      path
        ..lineTo(dx + 7, 110)
        ..quadraticBezierTo(dx + 4.5, 110 + l * 0.55, dx + 1.5, 110 + l)
        ..quadraticBezierTo(dx, 110 + l + 2.4, dx - 1.5, 110 + l)
        ..quadraticBezierTo(dx - 4.5, 110 + l * 0.55, dx - 7, 110);
      x = dx - 7;
    }
    path
      ..lineTo(math.min(x, 41.0), 110)
      ..quadraticBezierTo(36, 106, 38, 103)
      ..close();
    c
      ..drawPath(path, linear(const Rect.fromLTRB(36, 103, 164, 126), const [Color(0xFFFFD45E), Color(0xFFF6B42A), Color(0xFFE59A18)], stops: const [0, 0.4, 1]))
      ..drawLine(const Offset(44, 104.4), const Offset(150, 104.4), Paint()
        ..strokeWidth = 1.1
        ..strokeCap = StrokeCap.round
        ..color = Colors.white.withValues(alpha: 0.45));
  }

  void _tomato() {
    final shape = RRect.fromLTRBR(42, 96, 158, 104.5, const Radius.circular(4));
    c.drawRRect(shape, linear(shape.outerRect, const [Color(0xFFF0624A), Color(0xFFCF3523), Color(0xFFA82418)]));
    for (var i = 0; i < 7; i++) {
      c.drawOval(Rect.fromCenter(center: Offset(52 + i * 16.0, 100.5), width: 6, height: 2.6), fill(const Color(0xFFFFB199).withValues(alpha: 0.55)));
    }
  }

  static final Path _bunTopPath = Path()
    ..moveTo(36, 95)
    ..quadraticBezierTo(36, 100, 42, 100)
    ..lineTo(158, 100)
    ..quadraticBezierTo(164, 100, 164, 95)
    ..cubicTo(166, 66, 137, 50, 100, 50)
    ..cubicTo(63, 50, 34, 66, 36, 95)
    ..close();

  void _bunTop() {
    const box = Rect.fromLTRB(34, 50, 166, 100);
    c
      ..drawPath(
        _bunTopPath,
        radial(const Offset(84, 62), 96, const [Color(0xFFF6C77A), Color(0xFFDE9442), Color(0xFFB0652A), Color(0xFF834519)], const [0, 0.32, 0.72, 1]),
      )
      ..save()
      ..clipPath(_bunTopPath)
      ..drawRect(
        box,
        linear(box, [Colors.black.withValues(alpha: 0), Colors.black.withValues(alpha: 0.22)], stops: const [0.68, 1]),
      )
      ..restore()
      ..drawOval(const Rect.fromLTRB(60, 55, 104, 70), soft(Colors.white.withValues(alpha: 0.3), 5));
    for (final (x, y, a) in _sesame) {
      c
        ..save()
        ..translate(x, y)
        ..rotate(a)
        ..drawOval(Rect.fromCenter(center: const Offset(0.5, 0.9), width: 5.4, height: 2.8), fill(const Color(0xFF7A3F14).withValues(alpha: 0.35)))
        ..drawOval(Rect.fromCenter(center: Offset.zero, width: 5.4, height: 2.8), fill(const Color(0xFFFBF1D6)))
        ..restore();
    }
  }

  // ---------------------------------------------------------------- pizza

  static const _pizzaCentre = Offset(100, 112);
  static const _py = 0.42;
  static const _sliceFrom = math.pi * 0.06;
  static const _sliceSweep = math.pi / 4;
  static const _pizzaLand = 0.86;

  static final Path _sliceWedge = Path()
    ..moveTo(0, 0)
    ..arcTo(Rect.fromCircle(center: Offset.zero, radius: 90), _sliceFrom, _sliceSweep, false)
    ..close();

  static final Path _pieRest = Path.combine(
    PathOperation.difference,
    Path()..addOval(Rect.fromCircle(center: Offset.zero, radius: 90)),
    _sliceWedge,
  );

  // (radius, angle)
  static const _pepperoni = <(double, double)>[
    (40.0, 0.48), (22.0, 0.86), (46.0, 1.7), (20.0, 2.45), (47.0, 2.75), (30.0, 3.6), (50.0, 4.25), (16.0, 4.95), (44.0, 5.45), (6.0, 3.0),
  ];
  // (radius, angle, turn)
  static const _basil = <(double, double, double)>[(30.0, 1.28, 0.6), (54.0, 3.18, 2.2), (34.0, 4.62, -0.9), (58.0, 0.7, 1.9), (54.0, 5.9, -2.4)];

  static final _blisters = () {
    final r = math.Random(3);
    return [for (var i = 0; i < 30; i++) (p: polar(math.sqrt(r.nextDouble()) * 56, r.nextDouble() * 2 * math.pi), r: 1.2 + r.nextDouble() * 2.2, dark: r.nextDouble() < 0.6)];
  }();

  static final _char = () {
    final r = math.Random(9);
    return [for (var i = 0; i < 22; i++) (p: polar(65 + r.nextDouble() * 5, r.nextDouble() * 2 * math.pi), r: 0.8 + r.nextDouble() * 1.6)];
  }();

  /// Where a point of the pie (on its own plane, before turning) lands on
  /// the stage.
  static Offset _pieToStage(Offset p, {Offset lift = Offset.zero, Offset shift = Offset.zero, double rot = 0}) {
    final v = p + shift;
    final cr = math.cos(rot);
    final sr = math.sin(rot);
    return _pizzaCentre + lift + Offset(v.dx * cr - v.dy * sr, (v.dx * sr + v.dy * cr) * _py);
  }

  void _pieLayer({required Offset lift, required double rot, required double squash, required Path clip, Offset shift = Offset.zero, required void Function() draw}) {
    c
      ..save()
      ..translate(_pizzaCentre.dx + lift.dx, _pizzaCentre.dy + lift.dy)
      ..scale(1 + squash * 0.5, _py * (1 - squash))
      ..rotate(rot)
      ..translate(shift.dx, shift.dy)
      ..clipPath(clip);
    draw();
    c.restore();
  }

  void pizza() {
    final boardIn = Motion.span(s, 0.1, 0.5);
    final q = Motion.span(s, 0.28, _pizzaLand, Curves.linear);
    final ring = Motion.ring(s - _pizzaLand, freq: 3, decay: 8);
    final rot = -2.8 * math.pow(1 - q, 1.6).toDouble();
    final fallY = -96 * (1 - q * q);
    final lift = Motion.span(s, 1.0, 1.62, Motion.gentle);
    final bob = -2.2 * clock.wave(1) * idle;
    final sliceLift = Offset(15 * lift, -26 * lift + bob * lift);
    final sliceShift = polar(9 * lift, _sliceFrom + _sliceSweep / 2);

    final real = cutouts(const ['pie', 'board']);
    shadow(const Offset(100, 147), Motion.lerp(150, 176, boardIn), 18, 0.3 * boardIn, 7);
    faded(boardIn, () {
      c
        ..save()
        ..translate(100, 124)
        ..scale(Motion.lerp(0.94, 1, boardIn))
        ..translate(-100, -124);
      if (real != null) {
        // The photographed board, seen from above, laid into the painted
        // board's oval: its round part 172 × 72 about (100, 124).
        final board = real[1];
        final dst = Rect.fromLTWH(14, 88, board.width * 172 / board.height, 72);
        photo(board, dst.shift(const Offset(0, 6)), tint: const Color(0xFF6B3F1E));
        photo(board, dst);
      } else {
        _board();
      }
      c.restore();
    });
    final pieFace = real == null ? _pieFace : () => photo(real[0], Rect.fromCircle(center: Offset.zero, radius: 72));
    final pieEdge = real == null
        ? _pieEdge
        : () => photo(real[0], Rect.fromCircle(center: Offset.zero, radius: 72), tint: const Color(0xFF8A4A1C));

    if (q > 0) {
      faded(Motion.span(s, 0.28, 0.44, Curves.linear), () {
        // The pie's underside first, then its face.
        final at = Offset(0, fallY);
        shadow(Offset(100, 121 + fallY * 0.1), 150 * Motion.lerp(0.7, 1, q), 22 * Motion.lerp(0.7, 1, q), 0.28 * q * q, 6);
        _pieLayer(lift: at + const Offset(0, 5), rot: rot, squash: 0.08 * ring, clip: _pieRest, draw: pieEdge);
        _pieLayer(lift: at, rot: rot, squash: 0.08 * ring, clip: _pieRest, draw: pieFace);
        if (lift > 0) _strands(sliceLift, sliceShift, lift);
        _pieLayer(lift: at + sliceLift + const Offset(0, 5), rot: rot, squash: 0.08 * ring, shift: sliceShift, clip: _sliceWedge, draw: pieEdge);
        _pieLayer(lift: at + sliceLift, rot: rot, squash: 0.08 * ring, shift: sliceShift, clip: _sliceWedge, draw: pieFace);
      });
    }
    glint(_pieToStage(polar(44, 0.6), lift: sliceLift, shift: sliceShift) + const Offset(-4, -8), 5, twinkle(1.68, 0.5));
    steam(const Offset(96, 104), spread: 18, rise: 66, strength: Motion.span(s, 1.2, 1.9) * 0.9);
  }

  void _board() {
    c
      ..drawRRect(RRect.fromLTRBR(176, 119, 197, 130, const Radius.circular(5)), fill(const Color(0xFF8E5C31)))
      ..drawCircle(const Offset(191, 124.5), 2.2, fill(const Color(0xFF5E3A1C)))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 131), width: 172, height: 74), fill(const Color(0xFF7A4B26)))
      ..drawOval(
        Rect.fromCenter(center: const Offset(100, 124), width: 172, height: 72),
        radial(const Offset(86, 116), 96, const [Color(0xFFDDB079), Color(0xFFC08A52), Color(0xFFA06C3A)], const [0, 0.6, 1]),
      );
    final grain = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 0.8
      ..color = const Color(0xFF7A4B26).withValues(alpha: 0.18);
    for (final k in const [0.36, 0.58, 0.8]) {
      c.drawOval(Rect.fromCenter(center: const Offset(102, 125), width: 172 * k, height: 72 * k), grain);
    }
  }

  void _pieEdge() => c.drawCircle(Offset.zero, 72, fill(const Color(0xFF9C5A22)));

  void _pieFace() {
    c
      ..drawCircle(
        Offset.zero,
        72,
        radial(Offset.zero, 72, const [Color(0xFFF3C672), Color(0xFFF0BE66), Color(0xFFD28F40), Color(0xFFA9692B)], const [0, 0.84, 0.93, 1]),
      )
      ..drawCircle(Offset.zero, 62.5, fill(const Color(0xFFC4432B)))
      ..drawCircle(
        Offset.zero,
        60,
        radial(const Offset(-14, -10), 70, const [Color(0xFFFFEBAA), Color(0xFFF6CF62), Color(0xFFE8A93C)], const [0, 0.62, 1]),
      );
    for (final ch in _char) {
      c.drawCircle(ch.p, ch.r, fill(const Color(0xFF6E3410).withValues(alpha: 0.55)));
    }
    for (final b in _blisters) {
      c.drawCircle(b.p, b.r, fill(b.dark ? const Color(0xFFD58B33).withValues(alpha: 0.4) : const Color(0xFFFFF6D0).withValues(alpha: 0.5)));
    }
    for (final (r, a) in _pepperoni) {
      final at = polar(r, a);
      c
        ..drawCircle(at + const Offset(0.8, 1.2), 8.6, fill(const Color(0xFF6E1B10).withValues(alpha: 0.35)))
        ..drawCircle(at, 8.6, radial(at + const Offset(-2, -2), 10, const [Color(0xFFDC5A40), Color(0xFFB8321F), Color(0xFF8E2214)], const [0, 0.7, 1]))
        ..drawCircle(at + const Offset(-2.4, -2.6), 1.6, fill(Colors.white.withValues(alpha: 0.35)))
        ..drawCircle(at + const Offset(2.2, 1.4), 1.1, fill(const Color(0xFF7A1A0E).withValues(alpha: 0.5)));
    }
    for (final (r, a, turn) in _basil) {
      _leaf(polar(r, a), turn, 15, const Color(0xFF5DAA45), const Color(0xFF2E6A22));
    }
  }

  /// A leaf [length] long at [at], turned [turn] radians.
  void _leaf(Offset at, double turn, double length, Color light, Color deep) {
    final half = length / 2;
    final leaf = Path()
      ..moveTo(-half, 0)
      ..quadraticBezierTo(0, -length * 0.42, half, 0)
      ..quadraticBezierTo(0, length * 0.42, -half, 0)
      ..close();
    c
      ..save()
      ..translate(at.dx, at.dy)
      ..rotate(turn)
      ..drawPath(leaf, linear(Rect.fromLTRB(-half, -half, half, half), [light, deep]))
      ..drawLine(Offset(-half * 0.8, 0), Offset(half * 0.8, 0), Paint()
        ..strokeWidth = 0.7
        ..color = tint(light, 0.5).withValues(alpha: 0.7))
      ..restore();
  }

  /// Strands of cheese from the pie's cut edges to the lifted slice: thick
  /// while it is close, thinning as it pulls away, sagging between.
  void _strands(Offset lift, Offset shift, double p) {
    const points = <(double, double)>[(24.0, _sliceFrom), (46.0, _sliceFrom), (32.0, _sliceFrom + _sliceSweep), (54.0, _sliceFrom + _sliceSweep)];
    for (final (i, (r, a)) in points.indexed) {
      final inward = a == _sliceFrom ? 0.06 : -0.06;
      final from = _pieToStage(polar(r, a - inward));
      final to = _pieToStage(polar(r, a + inward), lift: lift, shift: shift);
      final gap = (to - from).distance;
      final sway = idle * 1.2 * clock.wave(1, i * 0.2);
      final control = Offset((from.dx + to.dx) / 2 + sway, math.max(from.dy, to.dy) + 4 + gap * 0.28);
      final strand = Path()
        ..moveTo(from.dx, from.dy)
        ..quadraticBezierTo(control.dx, control.dy, to.dx, to.dy);
      final width = (3.6 - gap * 0.07).clamp(0.8, 3.6);
      c
        ..drawPath(strand, Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeWidth = width
          ..color = const Color(0xFFF2C352).withValues(alpha: math.min(1.0, p * 3)))
        ..drawPath(strand, Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeWidth = width * 0.35
          ..color = const Color(0xFFFFF4C2).withValues(alpha: 0.7 * math.min(1.0, p * 3)));
    }
  }

  // ---------------------------------------------------------------- sushi

  // (x, foot y, start, kind: 0 salmon nigiri, 1 maki, 2 tuna nigiri)
  static const _sushiPhotos = ['board', 'salmon', 'tuna', 'maki_left', 'maki_right', 'chopsticks'];

  static const _sushiPieces = <(double, double, double, int)>[
    (56.0, 127.0, 0.46, 0),
    (98.0, 121.0, 0.62, 1),
    (122.0, 131.0, 0.76, 1),
    (154.0, 126.0, 0.92, 2),
  ];

  static final Path _boardTop = Path()
    ..moveTo(34, 103)
    ..lineTo(166, 103)
    ..quadraticBezierTo(171, 103, 172, 107)
    ..lineTo(183, 132)
    ..quadraticBezierTo(184, 137, 179, 137)
    ..lineTo(21, 137)
    ..quadraticBezierTo(16, 137, 17, 132)
    ..lineTo(28, 107)
    ..quadraticBezierTo(29, 103, 34, 103)
    ..close();

  void sushi() {
    final real = cutouts(_sushiPhotos);
    final boardIn = Motion.span(s, 0.12, 0.6);
    shadow(const Offset(100, 149), 176, 12, 0.3 * boardIn, 6);
    faded(boardIn, () {
      c
        ..save()
        ..translate(0, 12 * (1 - boardIn));
      if (real != null) {
        photo(real[0], standing(real[0], 100, 150, 166));
      } else {
        _hinoki();
      }
      c.restore();
    });

    // The chopsticks glide to their rest across the back of the board.
    final sticks = Motion.span(s, 1.24, 1.86, Motion.gentle);
    if (sticks > 0) {
      faded(Motion.span(s, 1.24, 1.4, Curves.linear), () {
        c
          ..save()
          ..translate(46 * (1 - sticks), -40 * (1 - sticks))
          ..translate(150, 96)
          ..rotate(-0.22 * (1 - sticks))
          ..translate(-150, -96);
        if (real != null) {
          photo(real[5], const Rect.fromLTWH(40, 84, 146, 11));
        } else {
          _chopsticks();
        }
        c.restore();
      });
    }
    _condiment(const Offset(80, 110), Motion.springIn(s, 1.18, 1.62, bounce: 0.5), wasabi: true);
    _condiment(const Offset(140, 109), Motion.springIn(s, 1.3, 1.74, bounce: 0.5), wasabi: false);

    for (final (x, foot, start, kind) in _sushiPieces) {
      final q = Motion.span(s, start, start + 0.56, Motion.gentle);
      if (q <= 0) continue;
      final settle = 2.4 * Motion.ring(s - start - 0.56, freq: 2.4, decay: 7);
      final at = Offset(x + 70 * (1 - q) - settle, foot - 7 * math.sin(math.pi * q));
      faded(Motion.span(s, start, start + 0.18, Curves.linear), () {
        if (real != null) {
          // The photographed board's top sits higher than the painted one.
          final piece = switch (kind) {
            0 => real[1],
            2 => real[2],
            _ => x < 110 ? real[3] : real[4],
          };
          shadow(Offset(at.dx, foot - 10), kind == 1 ? 22 : 40, 5, 0.32 * q, 3);
          photo(piece, standing(piece, at.dx, at.dy - 11, kind == 1 ? 22 : 46));
          return;
        }
        shadow(Offset(at.dx, foot + 1), kind == 1 ? 30 : 42, 6, 0.32 * q, 3);
        if (kind == 1) {
          _maki(at);
        } else {
          _nigiri(at, tuna: kind == 2, glossAt: sheenAt(1.6 + 0.08 * kind));
        }
      });
    }
    glint(const Offset(48, 104), 5, twinkle(1.72, 0.4));
    glint(const Offset(160, 108), 3.6, twinkle(1.9, 0.7));
  }

  void _hinoki() {
    c
      ..drawPath(
        Path()
          ..moveTo(17, 134)
          ..lineTo(183, 134)
          ..lineTo(183, 142)
          ..quadraticBezierTo(183, 145, 179, 145)
          ..lineTo(21, 145)
          ..quadraticBezierTo(17, 145, 17, 142)
          ..close(),
        linear(const Rect.fromLTRB(17, 134, 183, 145), const [Color(0xFFB88B55), Color(0xFF94683B)]),
      )
      ..drawRect(const Rect.fromLTRB(34, 145, 50, 150), fill(const Color(0xFF6E4A27)))
      ..drawRect(const Rect.fromLTRB(150, 145, 166, 150), fill(const Color(0xFF6E4A27)))
      ..drawPath(_boardTop, linear(const Rect.fromLTRB(17, 103, 183, 137), const [Color(0xFFE6C996), Color(0xFFF1DAAE), Color(0xFFD7B077)], stops: const [0, 0.55, 1]));
    final grain = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 0.7
      ..color = const Color(0xFF9C7442).withValues(alpha: 0.22);
    c
      ..save()
      ..clipPath(_boardTop);
    for (var i = 0; i < 7; i++) {
      final y = 107 + i * 4.6;
      c.drawPath(Path()..moveTo(14, y)..cubicTo(70, y - 1.6, 120, y + 1.8, 186, y - 0.6), grain);
    }
    c
      ..restore()
      ..drawLine(const Offset(19, 136.4), const Offset(181, 136.4), Paint()
        ..strokeWidth = 1
        ..color = Colors.white.withValues(alpha: 0.45));
  }

  void _chopsticks() {
    for (final (dy, shadeBy) in const [(0.0, 0.0), (6.5, 0.12)]) {
      final from = Offset(42, 99 + dy);
      final to = Offset(184, 88 + dy);
      final dir = (to - from) / (to - from).distance;
      final normal = Offset(-dir.dy, dir.dx);
      final stick = Path()
        ..moveTo(from.dx + normal.dx * 2.3, from.dy + normal.dy * 2.3)
        ..lineTo(to.dx + normal.dx * 1.1, to.dy + normal.dy * 1.1)
        ..lineTo(to.dx - normal.dx * 1.1, to.dy - normal.dy * 1.1)
        ..lineTo(from.dx - normal.dx * 2.3, from.dy - normal.dy * 2.3)
        ..close();
      final bounds = Rect.fromPoints(from, to).inflate(3);
      c
        ..drawPath(stick.shift(const Offset(1, 3)), soft(Colors.black.withValues(alpha: 0.18), 2))
        ..drawPath(stick, linear(bounds, [shade(const Color(0xFF3B1E17), shadeBy), shade(const Color(0xFF160A07), shadeBy)], begin: Alignment.topCenter, end: Alignment.bottomCenter))
        ..drawLine(from + normal * -0.8, to + normal * -0.3, Paint()
          ..strokeWidth = 0.6
          ..color = Colors.white.withValues(alpha: 0.35));
      // A band of gold leaf near the grip.
      final band0 = Offset.lerp(from, to, 0.16)!;
      final band1 = Offset.lerp(from, to, 0.22)!;
      c.drawLine(band0, band1, Paint()
        ..strokeWidth = 4.2
        ..shader = LinearGradient(colors: [tint(gold, 0.35), gold, shade(gold, 0.25)]).createShader(Rect.fromPoints(band0, band1).inflate(3)));
    }
    // The rest.
    final rest = RRect.fromLTRBR(160, 97, 176, 105, const Radius.circular(3));
    c.drawRRect(rest, linear(rest.outerRect, const [Color(0xFFF4EEE4), Color(0xFFD6CCBC)]));
  }

  void _condiment(Offset at, double pop, {required bool wasabi}) {
    if (pop <= 0) return;
    c
      ..save()
      ..translate(at.dx, at.dy)
      ..scale(math.max(0.01, pop));
    if (wasabi) {
      final blob = Path()
        ..moveTo(-8, 3)
        ..quadraticBezierTo(-7, -4, -1, -7)
        ..quadraticBezierTo(2, -9, 3, -5)
        ..quadraticBezierTo(9, -2, 8, 3)
        ..close();
      c
        ..drawOval(const Rect.fromLTRB(-9, 1, 9, 5), fill(Colors.black.withValues(alpha: 0.15)))
        ..drawPath(blob, linear(const Rect.fromLTRB(-8, -9, 8, 3), const [Color(0xFFB7D35E), Color(0xFF7E9F30)]))
        ..drawCircle(const Offset(-2, -4), 1.4, fill(Colors.white.withValues(alpha: 0.4)));
    } else {
      for (final (dx, dy, color) in const [(-4.0, 0.0, Color(0xFFEFA39C)), (3.0, -1.0, Color(0xFFF6BDB6)), (-1.0, -3.5, Color(0xFFFBD3CD))]) {
        c.drawOval(Rect.fromCenter(center: Offset(dx, dy), width: 11, height: 5.5), fill(color));
      }
    }
    c.restore();
  }

  void _nigiri(Offset at, {required bool tuna, required double glossAt}) {
    final x = at.dx;
    final y = at.dy;
    final rice = Rect.fromCenter(center: Offset(x, y - 7), width: 40, height: 15);
    c.drawRRect(RRect.fromRectAndRadius(rice, const Radius.circular(8)), radial(Offset(x - 6, y - 10), 26, const [Color(0xFFFFFFFF), Color(0xFFF2EEE4), Color(0xFFD9D2C3)], const [0, 0.6, 1]));
    for (var i = 0; i < 9; i++) {
      c.drawOval(Rect.fromCenter(center: Offset(x - 15 + i * 3.8, y - 3 - (i % 3) * 1.6), width: 3.2, height: 1.8), fill(const Color(0xFFE2DBCC)));
    }
    final slab = Path()
      ..moveTo(x - 24, y - 9)
      ..cubicTo(x - 22, y - 20, x - 6, y - 25, x + 6, y - 24)
      ..cubicTo(x + 18, y - 23, x + 25, y - 18, x + 24, y - 11)
      ..cubicTo(x + 20, y - 7, x - 18, y - 5, x - 24, y - 9)
      ..close();
    final box = Rect.fromLTRB(x - 25, y - 26, x + 25, y - 5);
    final colors = tuna
        ? const [Color(0xFFE0565A), Color(0xFFB72B3B), Color(0xFF8C1B2C)]
        : const [Color(0xFFFFB083), Color(0xFFF27E4C), Color(0xFFDC5F2E)];
    c
      ..drawPath(slab, linear(box, colors, begin: Alignment.topLeft, end: Alignment.bottomRight))
      ..save()
      ..clipPath(slab);
    final stripe = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = tuna ? 0.9 : 1.7
      ..color = (tuna ? const Color(0xFFF7A3A3) : const Color(0xFFFFE3D1)).withValues(alpha: tuna ? 0.35 : 0.75);
    for (var i = 0; i < 5; i++) {
      final sx = x - 20 + i * 10.0;
      c.drawPath(Path()..moveTo(sx, y - 26)..quadraticBezierTo(sx + 6, y - 16, sx + 2, y - 5), stripe);
    }
    c
      ..restore()
      ..drawOval(Rect.fromLTRB(x - 14, y - 23, x + 2, y - 19), soft(Colors.white.withValues(alpha: 0.5), 1.6));
    sheen(slab, box, glossAt, 0.45);
  }

  void _maki(Offset at) {
    final x = at.dx;
    final y = at.dy;
    const rx = 13.0;
    const ry = 5.2;
    const h = 17.0;
    final body = Path()
      ..moveTo(x - rx, y - h)
      ..lineTo(x - rx, y)
      ..arcTo(Rect.fromCenter(center: Offset(x, y), width: rx * 2, height: ry * 2), math.pi, -math.pi, false)
      ..lineTo(x + rx, y - h)
      ..close();
    c.drawPath(
      body,
      linear(
        Rect.fromLTRB(x - rx, y - h, x + rx, y + ry),
        const [Color(0xFF34443A), Color(0xFF17201A), Color(0xFF0C110D), Color(0xFF26322A)],
        stops: const [0, 0.35, 0.7, 1],
        begin: Alignment.centerLeft,
        end: Alignment.centerRight,
      ),
    );
    final top = Rect.fromCenter(center: Offset(x, y - h), width: rx * 2, height: ry * 2);
    c
      ..drawOval(top, fill(const Color(0xFF0E140F)))
      ..drawOval(top.deflate(1.4), radial(Offset(x - 3, y - h - 1), 14, const [Color(0xFFFFFFFF), Color(0xFFEAE4D8)]))
      ..drawOval(Rect.fromCenter(center: Offset(x - 2.2, y - h), width: 7, height: 4.4), fill(const Color(0xFFF07A48)))
      ..drawOval(Rect.fromCenter(center: Offset(x + 3, y - h + 0.4), width: 5.2, height: 3.4), fill(const Color(0xFF8DBF4A)))
      ..drawOval(Rect.fromCenter(center: Offset(x + 1, y - h - 2), width: 3.6, height: 2), fill(const Color(0xFFCFE6A0)));
    for (final (dx, dy) in const [(-8.0, 0.6), (-6.0, -2.6), (7.5, -1.8), (8.4, 1.4), (0.0, 3.6), (-4.0, 3.0)]) {
      c.drawCircle(Offset(x + dx, y - h + dy), 0.6, fill(const Color(0xFFD9CDB2)));
    }
  }

  // --------------------------------------------------------------- coffee

  static const _cupLand = 0.86;

  void coffee() {
    final saucerIn = Motion.span(s, 0.12, 0.52);
    shadow(const Offset(100, 150), Motion.lerp(130, 156, saucerIn), 16, 0.3 * saucerIn, 6);
    faded(saucerIn, () {
      c
        ..save()
        ..translate(0, 10 * (1 - saucerIn));
      _saucer();
      c.restore();
    });

    final q = Motion.span(s, 0.3, _cupLand, Curves.easeInCubic);
    if (q <= 0) return;
    final ring = Motion.ring(s - _cupLand, freq: 3, decay: 9);
    final art = Motion.span(s, 1.18, 1.62, Curves.easeOutCubic);
    final blob = Motion.span(s, 0.98, 1.3, Curves.easeOut);
    final pull = Motion.span(s, 1.48, 1.66, Curves.easeInOut);
    faded(Motion.span(s, 0.3, 0.46, Curves.linear), () {
      shadow(const Offset(100, 139), 76 * Motion.lerp(0.7, 1, q), 10, 0.3 * q, 3);
      c
        ..save()
        ..translate(100, 138 - 70 * (1 - q))
        ..scale(1 + 0.04 * ring, 1 - 0.06 * ring)
        ..translate(-100, -138);
      _cup(blob: blob * (1 - art), heart: art, pull: pull);
      c.restore();
    });

    // The milk: a fine stream from above that thins and lifts away.
    final pour = Motion.span(s, 0.94, 1.02, Curves.easeOut) * (1 - Motion.span(s, 1.44, 1.56, Curves.easeIn));
    if (pour > 0) {
      final top = Motion.lerp(-30, 72, Motion.span(s, 1.4, 1.58, Curves.easeIn));
      final stream = Path()
        ..moveTo(106, top)
        ..quadraticBezierTo(103, (top + 80) / 2, 101, 80);
      c.drawPath(stream, Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 3.2 * pour
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [const Color(0xFFFBF1E2).withValues(alpha: 0), const Color(0xFFFBF1E2), const Color(0xFFF4E4CC)],
          stops: const [0, 0.3, 1],
        ).createShader(Rect.fromLTRB(96, top, 110, 82)));
    }
    glint(const Offset(70, 70), 5, twinkle(1.75, 0.45));
    steam(const Offset(100, 70), spread: 13, rise: 74, strength: Motion.span(s, 1.5, 2.15), count: 2);
  }

  void _saucer() {
    c
      ..drawOval(Rect.fromCenter(center: const Offset(100, 143), width: 150, height: 38), fill(const Color(0xFFCFC6B9)))
      ..drawOval(
        Rect.fromCenter(center: const Offset(100, 140), width: 150, height: 38),
        radial(const Offset(86, 134), 84, const [Color(0xFFFFFFFF), Color(0xFFF3EEE7), Color(0xFFD9D1C5)], const [0, 0.6, 1]),
      )
      ..drawOval(Rect.fromCenter(center: const Offset(100, 140), width: 145, height: 35), Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2
        ..color = gold.withValues(alpha: 0.9))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 139), width: 90, height: 22), fill(const Color(0xFFE6DFD4)));
  }

  void _cup({required double blob, required double heart, required double pull}) {
    // The handle, behind the body on the end side.
    final handle = Path()
      ..moveTo(143, 92)
      ..cubicTo(170, 88, 172, 122, 138, 124);
    c
      ..drawPath(handle, Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 8
        ..color = const Color(0xFFD9D1C6))
      ..drawPath(handle, Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 4.6
        ..color = const Color(0xFFFBF8F4));
    final body = Path()
      ..moveTo(54, 80)
      ..cubicTo(54, 108, 60, 128, 70, 134)
      ..arcTo(Rect.fromCenter(center: const Offset(100, 134), width: 60, height: 16), math.pi, -math.pi, false)
      ..cubicTo(140, 128, 146, 108, 146, 80)
      ..close();
    c.drawPath(
      body,
      linear(
        const Rect.fromLTRB(54, 64, 146, 142),
        const [Color(0xFFD5CDC1), Color(0xFFFFFFFF), Color(0xFFF4EFE8), Color(0xFFC3BAAD)],
        stops: const [0, 0.32, 0.6, 1],
        begin: Alignment.centerLeft,
        end: Alignment.centerRight,
      ),
    );
    // A gold line just under the lip.
    c
      ..drawArc(Rect.fromCenter(center: const Offset(100, 88), width: 91, height: 32), 0.12, math.pi - 0.24, false, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.4
        ..color = gold)
      ..drawOval(Rect.fromCenter(center: const Offset(100, 80), width: 92, height: 32), fill(const Color(0xFFFBF8F3)))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 81), width: 84, height: 27), fill(const Color(0xFFE2D9CC)));
    const surface = Offset(100, 82);
    c
      ..drawOval(
        Rect.fromCenter(center: surface, width: 80, height: 25),
        radial(surface, 42, const [Color(0xFFBE814A), Color(0xFF8E5328), Color(0xFF5C3016)], const [0, 0.62, 1]),
      )
      ..drawOval(Rect.fromCenter(center: surface, width: 80, height: 25), Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..color = const Color(0xFFD9A46A).withValues(alpha: 0.5));

    // The latte art, on the coffee's own plane (seen at an angle).
    c
      ..save()
      ..translate(surface.dx, surface.dy)
      ..scale(1, 0.31);
    const foam = Color(0xFFF8EBD7);
    if (blob > 0) {
      c.drawCircle(const Offset(0, 4), 18 * blob, fill(foam.withValues(alpha: math.min(1.0, blob * 2))));
    }
    if (heart > 0) {
      c
        ..save()
        ..scale(Motion.lerp(0.7, 1, heart))
        ..drawPath(_heart(22), fill(foam.withValues(alpha: heart)))
        ..drawPath(_heart(15), Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.2
          ..color = const Color(0xFFB9824F).withValues(alpha: 0.45 * heart))
        ..drawPath(_heart(9), Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.8
          ..color = const Color(0xFFB9824F).withValues(alpha: 0.35 * heart))
        ..restore();
    }
    if (pull > 0) {
      c.drawLine(const Offset(0, -24), Offset(0, Motion.lerp(-24, 20, pull)), Paint()
        ..strokeWidth = 1.8
        ..strokeCap = StrokeCap.round
        ..color = const Color(0xFFA06A3C).withValues(alpha: 0.8));
    }
    c.restore();
  }

  /// A heart [size] across, its point towards the viewer.
  static Path _heart(double size) {
    final k = size / 22;
    return Path()
      ..moveTo(0, 20 * k)
      ..cubicTo(-30 * k, 2 * k, -18 * k, -26 * k, 0, -10 * k)
      ..cubicTo(18 * k, -26 * k, 30 * k, 2 * k, 0, 20 * k)
      ..close();
  }

  // ----------------------------------------------------------------- bowl

  static const _bowlLand = 0.56;
  static const _rim = Rect.fromLTRB(20, 70, 180, 114);

  // When each ingredient falls in.
  static const _greensAt = 0.46;
  static const _grainsAt = 0.64;
  static const _avocadoAt = 0.8;
  static const _tomatoAt = 0.96;
  static const _chickenAt = 1.12;

  static final Path _bowlInside = Path()
    ..addOval(_rim.deflate(3))
    ..addRect(const Rect.fromLTRB(-40, -200, 240, 92));

  static final Path _drizzle = () {
    final p = Path()..moveTo(48, 90);
    for (var i = 0; i < 6; i++) {
      final x = 48 + i * 19.0;
      p.cubicTo(x + 6, i.isEven ? 78 : 82, x + 13, i.isEven ? 102 : 104, x + 19, i.isEven ? 90 : 87);
    }
    return p;
  }();

  static final _greens = () {
    final r = math.Random(21);
    return [
      for (var i = 0; i < 16; i++)
        (
          at: Offset(36 + r.nextDouble() * 128, 80 + r.nextDouble() * 22),
          turn: r.nextDouble() * math.pi,
          size: 16 + r.nextDouble() * 10,
          tone: r.nextInt(3),
        ),
    ];
  }();

  static final _seeds = () {
    final r = math.Random(17);
    return [for (var i = 0; i < 18; i++) (at: Offset(46 + r.nextDouble() * 108, 80 + r.nextDouble() * 22), delay: r.nextDouble() * 0.3, turn: r.nextDouble() * math.pi)];
  }();

  void bowl() {
    final photos = this.photos;
    if (photos != null) {
      _photoBowl(photos);
      return;
    }
    final q = Motion.span(s, 0.14, _bowlLand, Curves.linear);
    if (q <= 0) return;
    final base = shade(palette.brand, 0.42);
    shadow(const Offset(100, 150), 104 * Motion.lerp(0.6, 1, q), 12, 0.36 * q * q, 5);
    drop(0.14, () => _bowlBack(base), height: 60, fall: _bowlLand - 0.14, give: 0.08);

    final settle = 1 - 0.08 * Motion.ring(s - _bowlLand, freq: 3.2, decay: 9);
    c
      ..save()
      ..translate(100, floor)
      ..scale(1, settle)
      ..translate(-100, -floor)
      ..save()
      ..clipPath(_bowlInside);
    drop(_greensAt, _bowlGreens, height: 110, fall: 0.3, foot: 104, give: 0.16);
    drop(_grainsAt, _grains, height: 110, fall: 0.3, foot: 92, give: 0.18);
    drop(_avocadoAt, _avocado, height: 110, fall: 0.3, foot: 106, give: 0.18);
    drop(_tomatoAt, _tomatoes, height: 110, fall: 0.3, foot: 92, give: 0.22);
    drop(_chickenAt, _chicken, height: 110, fall: 0.3, foot: 106, give: 0.18);

    // The dressing draws itself across, then the sesame falls.
    final dressing = Motion.span(s, 1.34, 1.78, Curves.easeInOut);
    if (dressing > 0) {
      for (final metric in _drizzle.computeMetrics()) {
        final line = metric.extractPath(0, metric.length * dressing);
        c
          ..drawPath(line.shift(const Offset(0, 1.2)), Paint()
            ..style = PaintingStyle.stroke
            ..strokeCap = StrokeCap.round
            ..strokeWidth = 2.6
            ..color = Colors.black.withValues(alpha: 0.12))
          ..drawPath(line, Paint()
            ..style = PaintingStyle.stroke
            ..strokeCap = StrokeCap.round
            ..strokeWidth = 2.4
            ..color = const Color(0xFFF5E6C8));
      }
    }
    for (final seed in _seeds) {
      final start = 1.46 + seed.delay;
      final f = Motion.span(s, start, start + 0.32, Curves.easeIn);
      if (f <= 0) continue;
      c
        ..save()
        ..translate(seed.at.dx, seed.at.dy - 60 * (1 - f))
        ..rotate(seed.turn + 3 * (1 - f))
        ..drawOval(Rect.fromCenter(center: Offset.zero, width: 3.4, height: 1.8), fill(const Color(0xFFF7EBCF).withValues(alpha: math.min(1.0, f * 3))))
        ..restore();
    }
    c.restore();
    if (q >= 1) _bowlFront(base);
    c.restore();

    final bodyPath = _bowlBody();
    sheen(bodyPath, const Rect.fromLTRB(20, 92, 180, 150), sheenAt(1.82), 0.22);
    glint(const Offset(44, 96), 5, twinkle(1.85, 0.35));
    glint(const Offset(150, 84), 3.6, twinkle(2.0, 0.65));
  }

  // The photographed bowl: its rim, measured on the photo, spans x 22–178
  // with its front lip at y 113, as the painted one does.
  static const _photoRim = Rect.fromLTRB(22, 44.3, 178, 113);
  static final Path _photoInside = Path()
    ..addOval(_photoRim.deflate(3))
    ..addRect(Rect.fromLTRB(-40, -200, 240, _photoRim.center.dy));

  /// The bowl from photographs: it lands, the leaves fall in, then avocado,
  /// chicken and tomatoes, each settling inside the rim, and sesame last.
  void _photoBowl(SignaturePhotos p) {
    final bowl = p['bowl'];
    final greens = p['greens'];
    final avocado = p['avocado'];
    final chicken = p['chicken'];
    final tomato = p['tomato'];
    if (bowl == null || greens == null || avocado == null || chicken == null || tomato == null) {
      return;
    }
    final q = Motion.span(s, 0.14, _bowlLand, Curves.linear);
    if (q <= 0) return;
    shadow(const Offset(100, 150), 116 * Motion.lerp(0.6, 1, q), 13, 0.4 * q * q, 6);
    drop(0.14, () => photo(bowl, standing(bowl, 100, 150, 156)), height: 60, fall: _bowlLand - 0.14, give: 0.08);

    final settle = 1 - 0.08 * Motion.ring(s - _bowlLand, freq: 3.2, decay: 9);
    final breathe = 0.006 * clock.wave(1) * idle;
    c
      ..save()
      ..translate(100, floor)
      ..scale(1 + breathe, settle - breathe)
      ..translate(-100, -floor)
      ..clipPath(_photoInside);
    drop(_greensAt, () => photo(greens, standing(greens, 100, 106, 142)), height: 110, fall: 0.3, foot: 104, give: 0.16);
    drop(_avocadoAt, () => photo(avocado, standing(avocado, 68, 96, 64)), height: 110, fall: 0.3, foot: 96, give: 0.18);
    drop(_tomatoAt, () => photo(chicken, standing(chicken, 134, 98, 72)), height: 110, fall: 0.3, foot: 98, give: 0.18);
    drop(_chickenAt, () => photo(tomato, standing(tomato, 102, 106, 54)), height: 110, fall: 0.3, foot: 106, give: 0.22);
    for (final seed in _seeds) {
      final start = 1.46 + seed.delay;
      final f = Motion.span(s, start, start + 0.32, Curves.easeIn);
      if (f <= 0) continue;
      c
        ..save()
        ..translate(seed.at.dx, seed.at.dy - 60 * (1 - f))
        ..rotate(seed.turn + 3 * (1 - f))
        ..drawOval(Rect.fromCenter(center: Offset.zero, width: 3.4, height: 1.8), fill(const Color(0xFFF7EBCF).withValues(alpha: math.min(1.0, f * 3))))
        ..restore();
    }
    c.restore();

    glint(const Offset(40, 92), 5, twinkle(1.85, 0.35));
    glint(const Offset(156, 70), 3.6, twinkle(2.0, 0.65));
  }

  static Path _bowlBody() => Path()
    ..moveTo(20, 92)
    ..cubicTo(22, 122, 48, 145, 70, 147)
    ..lineTo(130, 147)
    ..cubicTo(152, 145, 178, 122, 180, 92)
    ..arcTo(_rim, 0, math.pi, false)
    ..close();

  void _bowlBack(Color base) {
    final body = _bowlBody();
    c
      ..drawOval(Rect.fromCenter(center: const Offset(100, 147), width: 64, height: 8), fill(shade(base, 0.35)))
      ..drawPath(
        body,
        linear(
          const Rect.fromLTRB(20, 92, 180, 148),
          [tint(base, 0.18), base, shade(base, 0.38)],
          stops: const [0, 0.42, 1],
          begin: Alignment.centerLeft,
          end: Alignment.centerRight,
        ),
      )
      ..save()
      ..clipPath(body)
      ..drawRect(const Rect.fromLTRB(20, 92, 180, 148), linear(const Rect.fromLTRB(20, 92, 180, 148), [Colors.black.withValues(alpha: 0), Colors.black.withValues(alpha: 0.25)]))
      ..restore()
      // The glazed inside wall, and the cream lip around it.
      ..drawOval(_rim, linear(_rim, [shade(base, 0.25), shade(base, 0.55)]))
      ..drawOval(_rim, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 3
        ..color = const Color(0xFFF1E8D8));
  }

  void _bowlFront(Color base) {
    c
      ..drawArc(_rim, 0.02, math.pi - 0.04, false, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 3.2
        ..color = const Color(0xFFF6EFE3))
      ..drawArc(_rim.inflate(1.6), 0.25, math.pi - 0.5, false, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 0.8
        ..color = shade(base, 0.4).withValues(alpha: 0.6));
  }

  void _bowlGreens() {
    const tones = [(Color(0xFF8BC34A), Color(0xFF4E8B2A)), (Color(0xFF6FAF3E), Color(0xFF356E1E)), (Color(0xFFA8D36A), Color(0xFF5E9A33))];
    for (final g in _greens) {
      final (light, deep) = tones[g.tone];
      _leaf(g.at, g.turn, g.size, light, deep);
    }
  }

  void _grains() {
    c.drawOval(const Rect.fromLTRB(40, 74, 92, 94), radial(const Offset(62, 80), 30, const [Color(0xFFF2E2B8), Color(0xFFDCC48E)]));
    final r = math.Random(13);
    for (var i = 0; i < 40; i++) {
      final at = Offset(44 + r.nextDouble() * 44, 77 + r.nextDouble() * 14);
      c.drawCircle(at, 0.9, fill(r.nextBool() ? const Color(0xFFC4A46A) : const Color(0xFFFFF4D6)));
    }
  }

  void _avocado() {
    for (var i = 0; i < 5; i++) {
      final at = Offset(52 + i * 7.0, 102 - i * 1.6);
      c
        ..save()
        ..translate(at.dx, at.dy)
        ..rotate(-0.5 + i * 0.12);
      final slice = Path()
        ..moveTo(-12, 0)
        ..quadraticBezierTo(0, -12, 12, 0)
        ..quadraticBezierTo(0, -5, -12, 0)
        ..close();
      c
        ..drawPath(slice, linear(const Rect.fromLTRB(-12, -9, 12, 0), const [Color(0xFF3F6B22), Color(0xFF2C4F16)]))
        ..drawPath(
          Path()
            ..moveTo(-10.5, -0.4)
            ..quadraticBezierTo(0, -10, 10.5, -0.4)
            ..quadraticBezierTo(0, -5, -10.5, -0.4)
            ..close(),
          linear(const Rect.fromLTRB(-10, -8, 10, 0), const [Color(0xFFDDEA9A), Color(0xFFA5C752)]),
        )
        ..restore();
    }
  }

  void _tomatoes() {
    for (final at in const [Offset(124, 80), Offset(138, 84), Offset(128, 90), Offset(144, 92)]) {
      c
        ..drawCircle(at + const Offset(0.6, 1.2), 6.6, fill(Colors.black.withValues(alpha: 0.15)))
        ..drawCircle(at, 6.6, radial(at + const Offset(-1.5, -1.5), 8, const [Color(0xFFF26A52), Color(0xFFCB3222)]))
        ..drawCircle(at, 4.2, fill(const Color(0xFFF79A80).withValues(alpha: 0.75)))
        ..drawCircle(at + const Offset(-1.3, -0.4), 0.8, fill(const Color(0xFFFFE2B0)))
        ..drawCircle(at + const Offset(1.4, 0.8), 0.8, fill(const Color(0xFFFFE2B0)))
        ..drawCircle(at + const Offset(-2.4, -3), 1.1, fill(Colors.white.withValues(alpha: 0.5)));
    }
  }

  void _chicken() {
    for (var i = 0; i < 4; i++) {
      c
        ..save()
        ..translate(116 + i * 9.0, 104 - i * 1.4)
        ..rotate(0.28);
      final piece = RRect.fromLTRBR(-4.2, -9, 4.2, 9, const Radius.circular(3.4));
      c.drawRRect(piece, linear(piece.outerRect, const [Color(0xFFF0CF9C), Color(0xFFD9A867)], begin: Alignment.centerLeft, end: Alignment.centerRight));
      for (final y in const [-5.0, 0.0, 5.0]) {
        c.drawLine(Offset(-4, y + 2), Offset(4, y - 1), Paint()
          ..strokeWidth = 1.3
          ..color = const Color(0xFF7E4E26).withValues(alpha: 0.7));
      }
      c.restore();
    }
  }

  // --------------------------------------------------------------- cloche

  static const _clocheLand = 0.58;

  static final Path _dome = Path()
    ..moveTo(38, 132)
    ..cubicTo(38, 94, 64, 66, 100, 66)
    ..cubicTo(136, 66, 162, 94, 162, 132)
    ..arcTo(Rect.fromCenter(center: const Offset(100, 132), width: 124, height: 30), 0, math.pi, false)
    ..close();

  void cloche() {
    final q = Motion.span(s, 0.14, _clocheLand, Curves.linear);
    if (q <= 0) return;
    final ring = Motion.ring(s - _clocheLand, freq: 3, decay: 9);
    final open = Motion.span(s, 0.88, 1.5, Motion.gentle);
    final hover = -2 * clock.wave(1) * idle;
    shadow(const Offset(100, 151), 168 * Motion.lerp(0.6, 1, q), 16, 0.32 * q * q, 6);

    c
      ..save()
      ..translate(100, floor - 50 * (1 - q * q))
      ..scale(1 + 0.04 * ring, 1 - 0.06 * ring)
      ..translate(-100, -floor);
    faded(Motion.span(s, 0.14, 0.3, Curves.linear), () {
      _plate();
      // The warm light the lifted dome lets out.
      if (open > 0) {
        c.drawOval(
          Rect.fromCenter(center: const Offset(100, 124), width: 170, height: 86),
          radial(const Offset(100, 124), 86, [
            const Color(0xFFFFE6A6).withValues(alpha: (palette.dark ? 0.5 : 0.62) * open * (1 + 0.08 * clock.wave(1) * idle)),
            const Color(0xFFFFE6A6).withValues(alpha: 0),
          ]),
        );
      }
      _dish();
      steam(const Offset(100, 116), spread: 15, rise: 72, strength: open * 0.95);
      // The dome lifts and tips back on its far rim, like a lid on a hinge.
      c
        ..save()
        ..translate(0, -14 * open + hover * open)
        ..translate(160, 132)
        ..rotate(0.42 * open)
        ..translate(-160, -132);
      _domeArt();
      c.restore();
    });
    c.restore();

    glint(const Offset(74, 90), 5.5, twinkle(0.7, 0.3) * (1 - open));
    glint(const Offset(70, 118), 4, twinkle(1.62, 0.55) * open);
    glint(const Offset(134, 112), 3.4, twinkle(1.8, 0.8) * open);
  }

  void _plate() {
    c
      ..drawOval(Rect.fromCenter(center: const Offset(100, 143), width: 166, height: 40), fill(const Color(0xFFCBC2B5)))
      ..drawOval(
        Rect.fromCenter(center: const Offset(100, 140), width: 166, height: 40),
        radial(const Offset(86, 134), 92, const [Color(0xFFFFFFFF), Color(0xFFF2EDE6), Color(0xFFD6CEC2)], const [0, 0.62, 1]),
      )
      ..drawOval(Rect.fromCenter(center: const Offset(100, 140), width: 160, height: 37), Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.3
        ..color = gold.withValues(alpha: 0.9))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 139), width: 110, height: 25), fill(const Color(0xFFE9E2D7)));
  }

  void _dish() {
    // A swoosh of jus, then a seared medallion crowned with herbs.
    final swoosh = Path()
      ..moveTo(70, 142)
      ..quadraticBezierTo(100, 150, 134, 138);
    c
      ..drawPath(swoosh, Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 4.6
        ..color = shade(palette.brand, 0.2).withValues(alpha: 0.85))
      ..drawCircle(const Offset(66, 141), 1.8, fill(shade(palette.brand, 0.2).withValues(alpha: 0.85)))
      ..drawCircle(const Offset(140, 136), 1.4, fill(shade(palette.brand, 0.2).withValues(alpha: 0.85)));
    final side = Path()
      ..moveTo(80, 124)
      ..lineTo(80, 134)
      ..arcTo(Rect.fromCenter(center: const Offset(100, 134), width: 40, height: 12), math.pi, -math.pi, false)
      ..lineTo(120, 124)
      ..close();
    c
      ..drawPath(side, linear(const Rect.fromLTRB(80, 124, 120, 140), const [Color(0xFF8E4A26), Color(0xFF5E2C14)], begin: Alignment.centerLeft, end: Alignment.centerRight))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 124), width: 40, height: 12), radial(const Offset(96, 122), 22, const [Color(0xFFC07A45), Color(0xFF94512A)]));
    for (final x in const [90.0, 98.0, 106.0]) {
      c.drawLine(Offset(x, 127), Offset(x + 6, 121), Paint()
        ..strokeWidth = 1.2
        ..color = const Color(0xFF4A220E).withValues(alpha: 0.55));
    }
    _leaf(const Offset(98, 119), -0.5, 10, const Color(0xFF7CBF4E), const Color(0xFF3E7A26));
    _leaf(const Offset(104, 118), 0.7, 8, const Color(0xFF94CF63), const Color(0xFF4A8A2C));
  }

  void _domeArt() {
    const box = Rect.fromLTRB(38, 66, 162, 147);
    c
      ..drawPath(
        _dome,
        linear(
          box,
          const [Color(0xFF85898F), Color(0xFFD9DBDE), Color(0xFFFFFFFF), Color(0xFFC4C7CB), Color(0xFF73777D)],
          stops: const [0, 0.26, 0.38, 0.62, 1],
          begin: Alignment.centerLeft,
          end: Alignment.centerRight,
        ),
      )
      ..save()
      ..clipPath(_dome)
      ..drawRect(box, linear(box, [Colors.black.withValues(alpha: 0), Colors.black.withValues(alpha: 0.18)], stops: const [0.4, 1]))
      // The room's warm light, and the brand's colour, caught in the silver.
      ..drawOval(const Rect.fromLTRB(40, 112, 160, 150), soft(palette.brand.withValues(alpha: 0.18), 8))
      ..restore()
      ..drawPath(
        Path()
          ..moveTo(60, 120)
          ..quadraticBezierTo(58, 90, 80, 76),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeWidth = 3
          ..color = Colors.white.withValues(alpha: 0.75)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 1.2),
      )
      ..drawArc(Rect.fromCenter(center: const Offset(100, 132), width: 124, height: 30), 0, math.pi, false, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 3.4
        ..color = const Color(0xFF9EA2A7))
      ..drawArc(Rect.fromCenter(center: const Offset(100, 131), width: 122, height: 29), 0.3, math.pi - 0.6, false, Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1
        ..color = Colors.white.withValues(alpha: 0.6));
    // The gold knob.
    c
      ..drawRect(const Rect.fromLTRB(96.5, 58, 103.5, 67), linear(const Rect.fromLTRB(96, 58, 104, 67), [shade(gold, 0.2), tint(gold, 0.35), shade(gold, 0.3)], begin: Alignment.centerLeft, end: Alignment.centerRight))
      ..drawOval(Rect.fromCenter(center: const Offset(100, 55), width: 18, height: 12), radial(const Offset(97, 52), 11, [tint(gold, 0.6), gold, shade(gold, 0.35)], const [0, 0.55, 1]));
  }
}
