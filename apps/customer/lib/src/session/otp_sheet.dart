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

/// Opens the sign-in sheet (phone, then code). Completes with true once the
/// customer is signed in, false when they close it. Returns true at once
/// when already signed in.
Future<bool> showOtpSheet(BuildContext context) async {
  final container = ProviderScope.containerOf(context, listen: false);
  if (container.read(sessionControllerProvider).signedIn) return true;
  final result = await showAppSheet<bool>(
    context,
    builder: (sheetContext) => SingleChildScrollView(
      child: OtpForm(onSignedIn: () => Navigator.of(sheetContext).pop(true)),
    ),
  );
  return result ?? false;
}

/// Inline phone + code sign-in. The checkout embeds it for guests; the
/// sheet from [showOtpSheet] wraps it. [onSignedIn] runs once the token is
/// stored.
class OtpForm extends ConsumerStatefulWidget {
  const OtpForm({super.key, this.onSignedIn, this.showHeader = true});

  final VoidCallback? onSignedIn;

  /// Title and explanation above the fields.
  final bool showHeader;

  /// Digits in a code (the backend's `platform.otp.length`).
  static const codeLength = 6;

  @override
  ConsumerState<OtpForm> createState() => _OtpFormState();
}

class _OtpFormState extends ConsumerState<OtpForm> {
  final _phone = TextEditingController();
  final _code = TextEditingController();
  final _codeFocus = FocusNode();

  OtpChallenge? _challenge;
  bool _busy = false;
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
    if (_busy) return;
    if (phone.isEmpty) {
      setState(() => _phoneError = 'customer.auth.phone_required'.tr());
      return;
    }
    setState(() {
      _busy = true;
      _phoneError = null;
      _error = null;
    });
    try {
      final challenge = await ref.read(sessionControllerProvider.notifier).requestCode(phone);
      if (!mounted) return;
      unawaited(AppHaptics.success());
      _code.clear();
      setState(() {
        _busy = false;
        _challenge = challenge;
        _codeError = null;
      });
      _startResendCountdown(challenge.resendIn);
      _codeFocus.requestFocus();
    } on AppFailure catch (failure) {
      if (!mounted) return;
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
    if (code.length < OtpForm.codeLength) {
      setState(() => _codeError = 'customer.auth.code_incomplete'.tr());
      return;
    }
    setState(() {
      _busy = true;
      _codeError = null;
      _error = null;
    });
    try {
      await ref.read(sessionControllerProvider.notifier).verify(challenge.phone, code);
      if (!mounted) return;
      unawaited(AppHaptics.success());
      setState(() => _busy = false);
      widget.onSignedIn?.call();
    } on AppFailure catch (failure) {
      if (!mounted) return;
      unawaited(AppHaptics.error());
      setState(() {
        _busy = false;
        if (failure is ValidationFailure) {
          _codeError = failure.errorFor('code');
          _error = _codeError == null
              ? (failure.errorFor('phone') ?? failureText(failure))
              : null;
        } else {
          _error = failureText(failure);
        }
      });
    }
  }

  /// Demo sites: fills in the account's phone, asks for a code, fills in the
  /// demo code and signs in, the same steps a person takes by hand.
  Future<void> _demoSignIn(DemoAccount account, String code) async {
    if (_busy) return;
    _phone.text = account.phone;
    await _sendCode();
    if (!mounted || _challenge == null) return;
    _code.text = code;
    await _verify();
  }

  void _changeNumber() {
    _resendTimer?.cancel();
    setState(() {
      _challenge = null;
      _code.clear();
      _codeError = null;
      _error = null;
      _resendIn = 0;
    });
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

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final challenge = _challenge;

    return AutofillGroup(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (widget.showHeader) ...[
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Container(
                width: 52,
                height: 52,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: theme.colorScheme.primary.withValues(alpha: 0.1),
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  challenge == null ? Icons.phone_iphone_rounded : Icons.sms_rounded,
                  color: theme.colorScheme.primary,
                ),
              ),
            ),
            const SizedBox(height: AppSpace.lg),
            Text(
              challenge == null ? 'customer.auth.title'.tr() : 'customer.auth.code_title'.tr(),
              style: theme.textTheme.headlineSmall?.copyWith(
                fontWeight: FontWeight.w800,
                letterSpacing: -0.5,
              ),
            ),
            const SizedBox(height: AppSpace.xs),
            Text(
              challenge == null
                  ? 'customer.auth.subtitle'.tr()
                  : 'customer.auth.code_sent'.tr(args: [challenge.phone]),
              style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
            ),
            const SizedBox(height: AppSpace.xl),
          ],
          if (challenge == null) _phoneField() else _codeField(),
          if (_error != null) ...[
            const SizedBox(height: AppSpace.sm),
            Text(_error!, style: theme.textTheme.bodySmall?.copyWith(color: tokens.danger)),
          ],
          const SizedBox(height: AppSpace.lg),
          AppButton(
            label: challenge == null
                ? 'customer.auth.send_code'.tr()
                : 'customer.auth.verify'.tr(),
            icon: challenge == null ? Icons.sms_rounded : Icons.verified_user_rounded,
            size: AppButtonSize.large,
            isLoading: _busy,
            expand: true,
            onPressed: challenge == null ? _sendCode : _verify,
          ),
          if (challenge == null)
            DemoSignInPanel(
              app: 'customer',
              enabled: !_busy,
              onPick: (account, code) => unawaited(_demoSignIn(account, code)),
            ),
          if (challenge != null) ...[
            const SizedBox(height: AppSpace.sm),
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: AppSpace.sm,
              children: [
                TextButton(
                  onPressed: _busy ? null : _changeNumber,
                  child: Text('customer.auth.change_number'.tr()),
                ),
                TextButton(
                  onPressed: (_busy || _resendIn > 0) ? null : _sendCode,
                  child: Text(
                    _resendIn > 0
                        ? 'customer.auth.resend_in'.tr(args: ['$_resendIn'])
                        : 'customer.auth.resend'.tr(),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _phoneField() => TextField(
    controller: _phone,
    enabled: !_busy,
    autofocus: true,
    keyboardType: TextInputType.phone,
    textInputAction: TextInputAction.done,
    textDirection: kLtr,
    autofillHints: const [AutofillHints.telephoneNumber],
    inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.allow(RegExp(r'[0-9+ ]'))],
    onSubmitted: (_) => unawaited(_sendCode()),
    decoration: InputDecoration(
      labelText: 'customer.auth.phone_label'.tr(),
      hintText: 'customer.auth.phone_hint'.tr(),
      prefixIcon: const Icon(Icons.phone_iphone_rounded),
      errorText: _phoneError,
    ),
  );

  Widget _codeField() => TextField(
    controller: _code,
    focusNode: _codeFocus,
    enabled: !_busy,
    keyboardType: TextInputType.number,
    textInputAction: TextInputAction.done,
    textDirection: kLtr,
    textAlign: TextAlign.center,
    maxLength: OtpForm.codeLength,
    autofillHints: const [AutofillHints.oneTimeCode],
    inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.digitsOnly],
    style: Theme.of(context).textTheme.headlineSmall?.copyWith(
      letterSpacing: 10,
      fontWeight: FontWeight.w800,
      fontFeatures: AppTypography.tabular,
    ),
    onChanged: (value) {
      if (value.length == OtpForm.codeLength) unawaited(_verify());
    },
    onSubmitted: (_) => unawaited(_verify()),
    decoration: InputDecoration(
      labelText: 'customer.auth.code_label'.tr(),
      counterText: '',
      errorText: _codeError,
    ),
  );
}
