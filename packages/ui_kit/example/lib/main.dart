import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:ui_kit/ui_kit.dart';

void main() => runApp(const GalleryApp());

/// Sample brands so reviewers can see how each brand theme looks.
const _brands = <String, BrandColors>{
  'Company': BrandColors.company,
  'Burger House': BrandColors(primary: Color(0xFFC8102E), secondary: Color(0xFF1B1B1B)),
  'Pizza Roma': BrandColors(primary: Color(0xFF0B6E4F), secondary: Color(0xFFF4E9D8)),
  'Sushi Kumo': BrandColors(primary: Color(0xFF1F2A44), secondary: Color(0xFFE8B04B)),
};

class GalleryApp extends StatefulWidget {
  const GalleryApp({super.key, this.useGoogleFonts = true});

  /// Tests turn this off to stay offline.
  final bool useGoogleFonts;

  @override
  State<GalleryApp> createState() => _GalleryAppState();
}

class _GalleryAppState extends State<GalleryApp> {
  String _brand = 'Company';
  ThemeMode _mode = ThemeMode.light;
  Locale _locale = const Locale('en');

  bool get _arabic => _locale.languageCode == 'ar';

  @override
  Widget build(BuildContext context) {
    final brand = _brands[_brand]!;
    return MaterialApp(
      title: 'ui_kit gallery',
      debugShowCheckedModeBanner: false,
      locale: _locale,
      supportedLocales: const [Locale('en'), Locale('ar')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      themeMode: _mode,
      theme: AppTheme.light(brand, arabic: _arabic, useGoogleFonts: widget.useGoogleFonts),
      darkTheme: AppTheme.dark(brand, arabic: _arabic, useGoogleFonts: widget.useGoogleFonts),
      home: GalleryPage(
        brand: _brand,
        mode: _mode,
        arabic: _arabic,
        onBrand: (b) => setState(() => _brand = b),
        onToggleMode: () => setState(
          () => _mode = _mode == ThemeMode.light ? ThemeMode.dark : ThemeMode.light,
        ),
        onToggleLocale: () => setState(
          () => _locale = _arabic ? const Locale('en') : const Locale('ar'),
        ),
      ),
    );
  }
}

class GalleryPage extends StatefulWidget {
  const GalleryPage({
    super.key,
    required this.brand,
    required this.mode,
    required this.arabic,
    required this.onBrand,
    required this.onToggleMode,
    required this.onToggleLocale,
  });

  final String brand;
  final ThemeMode mode;
  final bool arabic;
  final ValueChanged<String> onBrand;
  final VoidCallback onToggleMode;
  final VoidCallback onToggleLocale;

  @override
  State<GalleryPage> createState() => _GalleryPageState();
}

class _GalleryPageState extends State<GalleryPage> {
  bool _loading = false;
  ConnectionStatus _connection = ConnectionStatus.online;
  int _offerKey = 0;
  int _swipeStep = 0;

  static const _tripStepsEn = ['Arrived at branch', 'Picked up', 'Arrived', 'Delivered'];
  static const _tripStepsAr = ['وصلت إلى الفرع', 'تم الاستلام', 'وصلت', 'تم التوصيل'];

  String t(String en, String ar) => widget.arabic ? ar : en;

  Future<void> _fakeSubmit() async {
    setState(() => _loading = true);
    await Future<void>.delayed(const Duration(milliseconds: 1200));
    if (mounted) setState(() => _loading = false);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final steps = widget.arabic ? _tripStepsAr : _tripStepsEn;
    final isTablet = MediaQuery.sizeOf(context).width >= 840;

    final sections = <Widget>[
      _Section(
        title: t('Buttons', 'الأزرار'),
        child: Wrap(
          spacing: AppSpace.md,
          runSpacing: AppSpace.md,
          children: [
            AppButton(label: t('Accept order', 'قبول الطلب'), icon: Icons.check_rounded, onPressed: _fakeSubmit, isLoading: _loading),
            AppButton(label: t('Details', 'التفاصيل'), variant: AppButtonVariant.secondary, onPressed: () {}),
            AppButton(label: t('Skip', 'تخطي'), variant: AppButtonVariant.ghost, onPressed: () {}),
            AppButton(label: t('Reject', 'رفض'), variant: AppButtonVariant.destructive, onPressed: () {}),
            AppButton(label: t('Disabled', 'غير متاح'), onPressed: null),
            AppButton(
              label: t('Kitchen size', 'حجم المطبخ'),
              size: AppButtonSize.kitchen,
              icon: Icons.restaurant_rounded,
              onPressed: () {},
            ),
          ],
        ),
      ),
      _Section(
        title: t('Swipe to confirm (driver flow)', 'اسحب للتأكيد (رحلة السائق)'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SwipeToConfirm(
              label: steps[_swipeStep % steps.length],
              onConfirmed: () async {
                // Simulates the API round trip before moving to the next trip step.
                await Future<void>.delayed(const Duration(milliseconds: 900));
                if (mounted) setState(() => _swipeStep++);
              },
            ),
            const SizedBox(height: AppSpace.md),
            SwipeToConfirm(label: t('Offline: disabled', 'غير متصل: معطل'), enabled: false, onConfirmed: () async {}),
          ],
        ),
      ),
      _Section(
        title: t('Status chips', 'حالات الطلب'),
        child: Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [
            StatusChip(label: t('New', 'جديد'), tone: StatusTone.brand, live: true),
            StatusChip(label: t('Preparing', 'قيد التحضير'), tone: StatusTone.warning, icon: Icons.local_fire_department_rounded),
            StatusChip(label: t('Ready', 'جاهز'), tone: StatusTone.success, icon: Icons.check_circle_rounded),
            StatusChip(label: t('On the way', 'في الطريق'), tone: StatusTone.info, live: true),
            StatusChip(label: t('Cancelled', 'ملغي'), tone: StatusTone.danger),
            StatusChip(label: t('Closed', 'مغلق'), large: true),
          ],
        ),
      ),
      _Section(
        title: t('Order cards', 'بطاقات الطلبات'),
        child: Column(
          children: [
            OrderCard(
              code: 'A-1042',
              highlighted: true,
              channelIcon: Icons.chat_rounded,
              channelLabel: 'WhatsApp',
              itemsSummary: t('2× Classic Burger · 1× Truffle Fries · 2× Cola', '٢× برجر كلاسيك · ١× بطاطس بالكمأة · ٢× كولا'),
              elapsed: const Duration(minutes: 1, seconds: 12),
              promise: const Duration(minutes: 2),
              note: t('No onions, extra sauce on the side', 'بدون بصل، صوص إضافي جانبي'),
              status: StatusChip(label: t('New', 'جديد'), tone: StatusTone.brand, live: true),
            ),
            const SizedBox(height: AppSpace.md),
            OrderCard(
              code: 'A-1039',
              channelIcon: Icons.phone_iphone_rounded,
              channelLabel: 'App',
              itemsSummary: t('1× Margherita · 1× Burrata Salad', '١× مارجريتا · ١× سلطة بوراتا'),
              elapsed: const Duration(minutes: 19, seconds: 40),
              promise: const Duration(minutes: 18),
              status: StatusChip(label: t('Preparing', 'قيد التحضير'), tone: StatusTone.warning),
              footer: Align(
                alignment: AlignmentDirectional.centerEnd,
                child: MoneyText(8450, currency: 'SAR', style: theme.textTheme.titleMedium),
              ),
            ),
          ],
        ),
      ),
      _Section(
        title: t('Countdown, ETA and money', 'العد التنازلي والوقت والمبالغ'),
        child: Row(
          children: [
            CountdownRing(
              key: ValueKey(_offerKey),
              total: const Duration(seconds: 30),
              onCompleted: () {},
            ),
            const SizedBox(width: AppSpace.xl),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  EtaText(
                    at: DateTime.now().add(const Duration(minutes: 14)),
                    minutesLabel: (m) => t('Arrives in $m min', 'يصل خلال $m دقيقة'),
                    dueLabel: t('Arriving now', 'يصل الآن'),
                    style: theme.textTheme.titleLarge,
                  ),
                  const SizedBox(height: AppSpace.xs),
                  Row(
                    children: [
                      MoneyText(12900, currency: 'SAR', style: theme.textTheme.titleMedium),
                      const SizedBox(width: AppSpace.sm),
                      MoneyText(15900, currency: 'SAR', strikethrough: true, style: theme.textTheme.bodyMedium),
                    ],
                  ),
                ],
              ),
            ),
            AppButton(
              label: t('Restart', 'إعادة'),
              variant: AppButtonVariant.ghost,
              onPressed: () => setState(() => _offerKey++),
            ),
          ],
        ),
      ),
      _Section(
        title: t('Loading skeleton', 'هيكل التحميل'),
        child: const SkeletonScope(
          child: Row(
            children: [
              Skeleton.circle(size: 48),
              SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Skeleton.line(width: 180),
                    SizedBox(height: AppSpace.sm),
                    Skeleton.line(),
                    SizedBox(height: AppSpace.sm),
                    Skeleton.line(width: 120),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
      _Section(
        title: t('Empty and error states', 'الحالات الفارغة والأخطاء'),
        child: Row(
          children: [
            Expanded(
              child: EmptyState(
                icon: Icons.receipt_long_rounded,
                title: t('No orders yet', 'لا توجد طلبات بعد'),
                message: t('New orders will ring here the moment they arrive.', 'ستظهر الطلبات الجديدة هنا مع تنبيه فور وصولها.'),
              ),
            ),
            Expanded(
              child: ErrorState(
                title: t('Connection lost', 'انقطع الاتصال'),
                message: t('We keep your changes and sync them when you are back online.', 'نحفظ تغييراتك ونزامنها عند عودة الاتصال.'),
                retryLabel: t('Try again', 'إعادة المحاولة'),
                onRetry: () {},
              ),
            ),
          ],
        ),
      ),
      _Section(
        title: t('Sheet and connection banner', 'النافذة السفلية وشريط الاتصال'),
        child: Wrap(
          spacing: AppSpace.md,
          runSpacing: AppSpace.md,
          children: [
            AppButton(
              label: t('Open sheet', 'فتح النافذة'),
              variant: AppButtonVariant.secondary,
              onPressed: () => showAppSheet<void>(
                context,
                title: t('Reject order?', 'رفض الطلب؟'),
                builder: (ctx) => Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(t('The customer gets an apology coupon automatically.', 'سيحصل العميل على قسيمة اعتذار تلقائيًا.')),
                    const SizedBox(height: AppSpace.xl),
                    AppButton(
                      label: t('Reject', 'رفض'),
                      variant: AppButtonVariant.destructive,
                      size: AppButtonSize.large,
                      expand: true,
                      onPressed: () => Navigator.of(ctx).pop(),
                    ),
                  ],
                ),
              ),
            ),
            for (final status in ConnectionStatus.values)
              ChoiceChip(
                label: Text(status.name),
                selected: _connection == status,
                onSelected: (_) => setState(() => _connection = status),
              ),
          ],
        ),
      ),
    ];

    return Scaffold(
      body: ConnectionBanner(
        status: _connection,
        offlineMessage: t('Offline: changes will sync automatically', 'غير متصل: ستتم مزامنة التغييرات تلقائيًا'),
        connectingMessage: t('Reconnecting…', 'جارٍ إعادة الاتصال…'),
        child: CustomScrollView(
          slivers: [
            SliverAppBar.large(
              title: Text(t('Design system', 'نظام التصميم')),
              actions: [
                PopupMenuButton<String>(
                  tooltip: t('Brand', 'العلامة'),
                  icon: const Icon(Icons.palette_outlined),
                  onSelected: widget.onBrand,
                  itemBuilder: (_) => [
                    for (final name in _brands.keys)
                      CheckedPopupMenuItem(value: name, checked: name == widget.brand, child: Text(name)),
                  ],
                ),
                IconButton(
                  tooltip: t('Language', 'اللغة'),
                  icon: const Icon(Icons.translate_rounded),
                  onPressed: widget.onToggleLocale,
                ),
                IconButton(
                  tooltip: t('Theme', 'المظهر'),
                  icon: Icon(widget.mode == ThemeMode.light ? Icons.dark_mode_outlined : Icons.light_mode_outlined),
                  onPressed: widget.onToggleMode,
                ),
                const SizedBox(width: AppSpace.sm),
              ],
            ),
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.xxxl),
              sliver: isTablet
                  ? SliverGrid.builder(
                      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                        maxCrossAxisExtent: 640,
                        mainAxisExtent: 460,
                        crossAxisSpacing: AppSpace.lg,
                        mainAxisSpacing: AppSpace.lg,
                      ),
                      itemCount: sections.length,
                      itemBuilder: (_, i) => SingleChildScrollView(child: sections[i]),
                    )
                  : SliverList.separated(
                      itemCount: sections.length,
                      separatorBuilder: (_, _) => const SizedBox(height: AppSpace.lg),
                      itemBuilder: (_, i) => sections[i],
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.xl),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              title.toUpperCase(),
              style: theme.textTheme.labelSmall?.copyWith(letterSpacing: 1.2),
            ),
            const SizedBox(height: AppSpace.lg),
            child,
          ],
        ),
      ),
    );
  }
}
