import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/auth_api.dart';
import '../shared/failure_text.dart';
import '../shell/app_routes.dart';
import 'otp_sheet.dart';
import 'session_controller.dart';

/// Stable keys for tests.
abstract final class WhatsAppLinkKeys {
  static const signingIn = ValueKey<String>('wa_link.signing_in');
  static const expired = ValueKey<String>('wa_link.expired');
  static const failed = ValueKey<String>('wa_link.failed');
  static const continueAsGuest = ValueKey<String>('wa_link.continue');
  static const signInWithCode = ValueKey<String>('wa_link.sign_in');
  static const retry = ValueKey<String>('wa_link.retry');
}

enum _LinkPhase { signingIn, expired, failed }

/// `/wa/{token}?b={brandSlug}`: where the button in a WhatsApp chat lands.
///
/// Full screen and branded from the first frame: it exchanges the one-time
/// token for a session (stored like an OTP sign-in) and goes straight to
/// where the link points (`redirect`, else the brand). A used or expired
/// link offers one clear way on: the brand's menu as a guest, or a sign-in
/// with a code.
class WhatsAppLinkScreen extends ConsumerStatefulWidget {
  const WhatsAppLinkScreen({super.key, required this.token, this.brandSlug});

  final String token;

  /// The `b` query parameter: the brand the conversation is about.
  final String? brandSlug;

  @override
  ConsumerState<WhatsAppLinkScreen> createState() => _WhatsAppLinkScreenState();
}

class _WhatsAppLinkScreenState extends ConsumerState<WhatsAppLinkScreen> {
  _LinkPhase _phase = _LinkPhase.signingIn;
  AppFailure? _failure;

  String get _fallback => whatsAppFallbackPath(widget.brandSlug);

  @override
  void initState() {
    super.initState();
    // After the first frame: the branded screen shows at once, and the
    // result can navigate.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) unawaited(_exchange());
    });
  }

  Future<void> _exchange() async {
    if (_phase != _LinkPhase.signingIn) setState(() => _phase = _LinkPhase.signingIn);
    final session = ref.read(sessionControllerProvider.notifier);
    final token = widget.token.trim();
    try {
      if (token.isEmpty) throw const NotFoundFailure();
      final redirect = await session.signInWithWhatsAppLink(token);
      if (!mounted) return;
      _arrive(whatsAppLinkTarget(redirect: redirect, brandSlug: widget.brandSlug), welcome: true);
    } on AppFailure catch (failure) {
      if (!mounted) return;
      final expired = isExpiredLinkFailure(failure);
      // Already signed in on this browser: a stale link changes nothing.
      if (expired && ref.read(sessionControllerProvider).signedIn) {
        _arrive(_fallback);
        return;
      }
      unawaited(AppHaptics.error());
      setState(() {
        _phase = expired ? _LinkPhase.expired : _LinkPhase.failed;
        _failure = failure;
      });
    }
  }

  void _arrive(String path, {bool welcome = false}) {
    if (welcome) {
      unawaited(AppHaptics.success());
      final name = ref.read(sessionControllerProvider).user?.name.trim() ?? '';
      ScaffoldMessenger.maybeOf(context)
        ?..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(
              name.isEmpty
                  ? 'customer.wa_link.welcome'.tr()
                  : 'customer.wa_link.welcome_name'.tr(args: [name]),
            ),
          ),
        );
    }
    context.go(path);
  }

  Future<void> _signInWithCode() async {
    final signedIn = await showOtpSheet(context);
    if (signedIn && mounted) _arrive(_fallback, welcome: true);
  }

  @override
  Widget build(BuildContext context) {
    final Widget body = switch (_phase) {
      _LinkPhase.signingIn => const _SigningIn(key: WhatsAppLinkKeys.signingIn),
      _LinkPhase.expired => _LinkProblem(
        key: WhatsAppLinkKeys.expired,
        icon: Icons.link_off_rounded,
        title: 'customer.wa_link.expired_title'.tr(),
        message: 'customer.wa_link.expired_body'.tr(),
        primaryKey: WhatsAppLinkKeys.continueAsGuest,
        primaryLabel: _continueLabel(),
        primaryIcon: Icons.restaurant_menu_rounded,
        onPrimary: () => _arrive(_fallback),
        secondaryKey: WhatsAppLinkKeys.signInWithCode,
        secondaryLabel: 'customer.wa_link.sign_in'.tr(),
        onSecondary: () => unawaited(_signInWithCode()),
      ),
      _LinkPhase.failed => _LinkProblem(
        key: WhatsAppLinkKeys.failed,
        icon: Icons.wifi_off_rounded,
        title: 'customer.wa_link.failed_title'.tr(),
        message: failureText(_failure ?? const UnknownFailure('')),
        primaryKey: WhatsAppLinkKeys.retry,
        primaryLabel: 'actions.retry'.tr(),
        primaryIcon: Icons.refresh_rounded,
        onPrimary: () => unawaited(_exchange()),
        secondaryKey: WhatsAppLinkKeys.continueAsGuest,
        secondaryLabel: _continueLabel(),
        onSecondary: () => _arrive(_fallback),
      ),
    };

    return Scaffold(
      body: DecoratedBox(
        decoration: BoxDecoration(
          gradient: _backdrop(Theme.of(context).colorScheme, FreshStyle.of(context).page),
        ),
        child: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppSpace.xl),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 420),
                child: SoftCard(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpace.xl,
                    AppSpace.xxl,
                    AppSpace.xl,
                    AppSpace.xl,
                  ),
                  child: AnimatedSwitcher(
                    duration: AppMotion.base,
                    switchInCurve: AppMotion.standard,
                    switchOutCurve: AppMotion.exit,
                    child: body,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  String _continueLabel() {
    final slug = widget.brandSlug?.trim() ?? '';
    return slug.isEmpty ? 'customer.wa_link.browse'.tr() : 'customer.wa_link.continue'.tr();
  }

  /// A soft wash of the brand colour from the top.
  static LinearGradient _backdrop(ColorScheme scheme, Color page) => LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [Color.alphaBlend(scheme.primary.withValues(alpha: 0.12), page), page],
    stops: const [0, 0.6],
  );
}

/// The app's mark, large, as on the launch screen.
class _Mark extends StatelessWidget {
  const _Mark({required this.icon});

  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Center(
      child: Container(
        width: 88,
        height: 88,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [scheme.primary, Color.lerp(scheme.primary, scheme.secondary, 0.35)!],
          ),
          shape: BoxShape.circle,
          border: Border.all(color: scheme.secondary, width: 3),
          boxShadow: [
            BoxShadow(
              color: scheme.primary.withValues(alpha: 0.3),
              blurRadius: 24,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: Icon(icon, size: 40, color: AppTheme.onColor(scheme.primary)),
      ),
    );
  }
}

class _SigningIn extends StatelessWidget {
  const _SigningIn({super.key});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      liveRegion: true,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const _Mark(icon: Icons.restaurant_rounded),
          const SizedBox(height: AppSpace.xl),
          Text(
            'customer.wa_link.signing_in'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: AppSpace.sm),
          Text(
            'customer.wa_link.signing_in_hint'.tr(),
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
          ),
          const SizedBox(height: AppSpace.xl),
          const Center(
            child: SizedBox.square(
              dimension: 28,
              child: CircularProgressIndicator(strokeWidth: 2.6),
            ),
          ),
        ],
      ),
    );
  }
}

/// A link that can't sign in: what happened and the ways on.
class _LinkProblem extends StatelessWidget {
  const _LinkProblem({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    required this.primaryKey,
    required this.primaryLabel,
    required this.primaryIcon,
    required this.onPrimary,
    required this.secondaryKey,
    required this.secondaryLabel,
    required this.onSecondary,
  });

  final IconData icon;
  final String title;
  final String message;
  final Key primaryKey;
  final String primaryLabel;
  final IconData primaryIcon;
  final VoidCallback onPrimary;
  final Key secondaryKey;
  final String secondaryLabel;
  final VoidCallback onSecondary;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Mark(icon: icon),
        const SizedBox(height: AppSpace.xl),
        Text(
          title,
          textAlign: TextAlign.center,
          style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: AppSpace.sm),
        Text(
          message,
          textAlign: TextAlign.center,
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
        ),
        const SizedBox(height: AppSpace.xxl),
        AppButton(
          key: primaryKey,
          label: primaryLabel,
          icon: primaryIcon,
          size: AppButtonSize.large,
          expand: true,
          onPressed: onPrimary,
        ),
        const SizedBox(height: AppSpace.sm),
        AppButton(
          key: secondaryKey,
          label: secondaryLabel,
          variant: AppButtonVariant.ghost,
          expand: true,
          onPressed: onSecondary,
        ),
      ],
    );
  }
}
