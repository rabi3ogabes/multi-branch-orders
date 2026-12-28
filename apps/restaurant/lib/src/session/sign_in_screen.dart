import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import 'session_controller.dart';

/// Phone OTP sign-in for staff: number, then the code. Staff accounts are
/// created by the admin panel; the server explains when a number can't sign in.
class SignInScreen extends ConsumerStatefulWidget {
  const SignInScreen({super.key});

  @override
  ConsumerState<SignInScreen> createState() => _SignInScreenState();
}

enum _Step { phone, code }

class _SignInScreenState extends ConsumerState<SignInScreen> {
  static const _codeLength = 6;

  final _phone = TextEditingController();
  final _code = TextEditingController();
  final _codeFocus = FocusNode();

  _Step _step = _Step.phone;
  bool _busy = false;
  OtpChallenge? _challenge;
  String? _phoneError;
  String? _codeError;
  String? _error;
  int _resendIn = 0;
  Timer? _resendTimer;

  @override
  void dispose() {
    _resendTimer?.cancel();
    _phone.dispose();
    _code.dispose();
    _codeFocus.dispose();
    super.dispose();
  }

  Future<void> _sendCode() async {
    final phone = _phone.text.trim();
    if (phone.isEmpty) {
      setState(() => _phoneError = 'restaurant.sign_in.phone_required'.tr());
      return;
    }
    setState(() {
      _busy = true;
      _phoneError = null;
      _error = null;
    });
    final result = await ref.read(sessionControllerProvider.notifier).requestOtp(phone);
    if (!mounted) return;
    switch (result) {
      case Success(value: final challenge):
        unawaited(AppHaptics.success());
        _code.clear();
        setState(() {
          _busy = false;
          _challenge = challenge;
          _step = _Step.code;
          _codeError = null;
        });
        _startResendCountdown(challenge.resendIn);
        _codeFocus.requestFocus();
      case Failure(:final failure):
        unawaited(AppHaptics.error());
        setState(() {
          _busy = false;
          _phoneError = failure is ValidationFailure ? failure.errorFor('phone') : null;
          _error = _phoneError == null ? failureText(failure) : null;
        });
    }
  }

  Future<void> _verify() async {
    final challenge = _challenge;
    final code = _code.text.trim();
    if (challenge == null || _busy) return;
    if (code.length < _codeLength) {
      setState(() => _codeError = 'restaurant.sign_in.code_incomplete'.tr());
      return;
    }
    setState(() {
      _busy = true;
      _codeError = null;
      _error = null;
    });
    final failure = await ref
        .read(sessionControllerProvider.notifier)
        .verifyOtp(phone: challenge.phone, code: code);
    // On success the router leaves this screen by itself.
    if (!mounted) return;
    if (failure == null) {
      unawaited(AppHaptics.success());
      setState(() => _busy = false);
      return;
    }
    unawaited(AppHaptics.error());
    setState(() {
      _busy = false;
      if (failure is ValidationFailure) {
        _codeError = failure.errorFor('code');
        _error = _codeError == null ? (failure.errorFor('phone') ?? failureText(failure)) : null;
      } else {
        _error = failureText(failure);
      }
    });
  }

  /// Demo sites: fills in the account's phone, asks for a code, fills in the
  /// demo code and signs in, the same steps a person takes by hand.
  Future<void> _demoSignIn(DemoAccount account, String code) async {
    if (_busy) return;
    _phone.text = account.phone;
    await _sendCode();
    if (!mounted || _step != _Step.code) return;
    _code.text = code;
    await _verify();
  }

  void _startResendCountdown(Duration wait) {
    _resendTimer?.cancel();
    setState(() => _resendIn = wait.inSeconds);
    _resendTimer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) {
        timer.cancel();
        return;
      }
      setState(() => _resendIn = _resendIn > 0 ? _resendIn - 1 : 0);
      if (_resendIn == 0) timer.cancel();
    });
  }

  void _changeNumber() {
    _resendTimer?.cancel();
    setState(() {
      _step = _Step.phone;
      _challenge = null;
      _codeError = null;
      _error = null;
      _resendIn = 0;
    });
  }

  @override
  Widget build(BuildContext context) {
    final arabic = AppLocales.isRtl(context.locale);
    return Scaffold(
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final wide = constraints.maxWidth >= 840;
            final form = _buildForm(context);
            return Stack(
              children: [
                if (wide)
                  Row(
                    children: [
                      const Expanded(child: _Hero()),
                      Expanded(child: Center(child: form)),
                    ],
                  )
                else
                  Center(child: form),
                PositionedDirectional(
                  top: AppSpace.md,
                  end: AppSpace.md,
                  child: TextButton.icon(
                    onPressed: () => unawaited(
                      context.setLocale(arabic ? AppLocales.en : AppLocales.ar),
                    ),
                    icon: const Icon(Icons.translate_rounded),
                    label: Text(arabic ? 'English' : 'العربية'),
                    style: TextButton.styleFrom(minimumSize: const Size(AppTouch.min, AppTouch.min)),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _buildForm(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final onCode = _step == _Step.code;
    final challenge = _challenge;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(AppSpace.xl),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 440),
        child: AnimatedSwitcher(
          duration: AppMotion.base,
          switchInCurve: AppMotion.standard,
          switchOutCurve: AppMotion.exit,
          child: Column(
            key: ValueKey(_step),
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Icon(
                onCode ? Icons.sms_rounded : Icons.storefront_rounded,
                size: 40,
                color: theme.colorScheme.primary,
              ),
              const SizedBox(height: AppSpace.lg),
              Text(
                onCode
                    ? 'restaurant.sign_in.code_title'.tr()
                    : 'restaurant.sign_in.title'.tr(),
                style: theme.textTheme.headlineLarge,
              ),
              const SizedBox(height: AppSpace.sm),
              Text(
                onCode && challenge != null
                    ? 'restaurant.sign_in.code_subtitle'.tr(args: [challenge.phone])
                    : 'restaurant.sign_in.subtitle'.tr(),
                style: theme.textTheme.bodyLarge?.copyWith(color: tokens.textMuted),
              ),
              const SizedBox(height: AppSpace.xl),
              if (onCode) _codeField(theme) else _phoneField(theme),
              if (_error != null) ...[
                const SizedBox(height: AppSpace.md),
                _ErrorLine(message: _error!),
              ],
              const SizedBox(height: AppSpace.xl),
              AppButton(
                label: onCode
                    ? 'restaurant.sign_in.verify'.tr()
                    : 'restaurant.sign_in.send_code'.tr(),
                icon: onCode ? Icons.lock_open_rounded : Icons.arrow_forward_rounded,
                size: AppButtonSize.kitchen,
                expand: true,
                isLoading: _busy,
                onPressed: onCode ? _verify : _sendCode,
              ),
              if (!onCode)
                DemoSignInPanel(
                  app: 'restaurant',
                  enabled: !_busy,
                  onPick: (account, code) => unawaited(_demoSignIn(account, code)),
                ),
              if (onCode) ...[
                const SizedBox(height: AppSpace.md),
                Row(
                  children: [
                    Expanded(
                      child: AppButton(
                        label: _resendIn > 0
                            ? 'restaurant.sign_in.resend_in'.tr(args: ['$_resendIn'])
                            : 'restaurant.sign_in.resend'.tr(),
                        variant: AppButtonVariant.ghost,
                        size: AppButtonSize.large,
                        onPressed: _resendIn > 0 || _busy ? null : _sendCode,
                      ),
                    ),
                    const SizedBox(width: AppSpace.sm),
                    Expanded(
                      child: AppButton(
                        label: 'restaurant.sign_in.change_number'.tr(),
                        variant: AppButtonVariant.ghost,
                        size: AppButtonSize.large,
                        onPressed: _busy ? null : _changeNumber,
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _phoneField(ThemeData theme) {
    return TextField(
      controller: _phone,
      autofocus: true,
      enabled: !_busy,
      keyboardType: TextInputType.phone,
      textInputAction: TextInputAction.done,
      textDirection: kLtr,
      autofillHints: const [AutofillHints.telephoneNumber],
      inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.allow(RegExp(r'[0-9+ ]'))],
      style: theme.textTheme.headlineSmall,
      decoration: InputDecoration(
        labelText: 'restaurant.sign_in.phone_label'.tr(),
        hintText: 'restaurant.sign_in.phone_hint'.tr(),
        errorText: _phoneError,
        prefixIcon: const Icon(Icons.phone_iphone_rounded),
        border: const OutlineInputBorder(borderRadius: AppRadius.mdAll),
        contentPadding: const EdgeInsets.symmetric(
          horizontal: AppSpace.lg,
          vertical: AppSpace.lg,
        ),
      ),
      onChanged: (_) {
        if (_phoneError != null || _error != null) {
          setState(() {
            _phoneError = null;
            _error = null;
          });
        }
      },
      onSubmitted: (_) => unawaited(_sendCode()),
    );
  }

  Widget _codeField(ThemeData theme) {
    return TextField(
      controller: _code,
      focusNode: _codeFocus,
      enabled: !_busy,
      keyboardType: TextInputType.number,
      textInputAction: TextInputAction.done,
      textAlign: TextAlign.center,
      textDirection: kLtr,
      maxLength: _codeLength,
      autofillHints: const [AutofillHints.oneTimeCode],
      inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.digitsOnly],
      style: theme.textTheme.displaySmall?.copyWith(
        letterSpacing: 12,
        fontFeatures: AppTypography.tabular,
      ),
      decoration: InputDecoration(
        counterText: '',
        errorText: _codeError,
        hintText: '• ' * _codeLength,
        border: const OutlineInputBorder(borderRadius: AppRadius.mdAll),
        contentPadding: const EdgeInsets.symmetric(vertical: AppSpace.lg),
      ),
      onChanged: (value) {
        if (_codeError != null || _error != null) {
          setState(() {
            _codeError = null;
            _error = null;
          });
        }
        if (value.length == _codeLength) unawaited(_verify());
      },
      onSubmitted: (_) => unawaited(_verify()),
    );
  }
}

class _ErrorLine extends StatelessWidget {
  const _ErrorLine({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return Semantics(
      liveRegion: true,
      child: DecoratedBox(
        decoration: BoxDecoration(color: tokens.dangerSoft, borderRadius: AppRadius.mdAll),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.error_outline_rounded, color: tokens.danger, size: 20),
              const SizedBox(width: AppSpace.sm),
              Expanded(
                child: Text(
                  message,
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: tokens.danger),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The brand side of the wide sign-in layout.
class _Hero extends StatelessWidget {
  const _Hero();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsets.all(AppSpace.xl),
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: AppRadius.xlAll,
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [
              scheme.primary.withValues(alpha: 0.22),
              tokens.surfaceRaised,
            ],
          ),
          border: Border.all(color: tokens.border.withValues(alpha: 0.6)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.xxl),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.end,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              DecoratedBox(
                decoration: BoxDecoration(
                  color: scheme.primary,
                  borderRadius: AppRadius.lgAll,
                  boxShadow: AppShadows.md,
                ),
                child: Padding(
                  padding: const EdgeInsets.all(AppSpace.lg),
                  child: Icon(Icons.restaurant_menu_rounded, size: 36, color: scheme.onPrimary),
                ),
              ),
              const SizedBox(height: AppSpace.xl),
              Text('app.restaurant'.tr(), style: theme.textTheme.displaySmall),
              const SizedBox(height: AppSpace.sm),
              Text(
                'shell.tagline_restaurant'.tr(),
                style: theme.textTheme.titleLarge?.copyWith(color: tokens.textMuted),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
