import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../bootstrap/core_providers.dart';
import '../network/api_client.dart';
import '../result/result.dart';

/// One seeded account a demo site offers as a one-tap sign-in.
@immutable
class DemoAccount {
  const DemoAccount({
    required this.name,
    required this.phone,
    required this.role,
    this.brand,
    this.branch,
  });

  factory DemoAccount.fromJson(Map<String, Object?> json) => DemoAccount(
    name: json['name'] as String? ?? '',
    phone: json['phone'] as String? ?? '',
    role: json['role'] as String? ?? '',
    brand: json['brand'] as String?,
    branch: json['branch'] as String?,
  );

  final String name;

  /// E.164, sent as is to `auth/otp/request`.
  final String phone;

  /// `driver`, `branch_manager`… (see `demo.roles` in the translations).
  final String role;

  /// The brand and branch a branch-app account works at; null for the rest.
  final String? brand;
  final String? branch;

  /// What its button says: the branch for a branch account (its staff marked
  /// as such), else the role and first name.
  String get label {
    final where = branch;
    if (where == null || where.isEmpty) {
      return '${'demo.roles.$role'.tr()} · ${name.split(' ').first}';
    }
    final place = [?brand, where].where((part) => part.isNotEmpty).join(' · ');
    return role == 'branch_staff' ? '$place · ${'demo.roles.$role'.tr()}' : place;
  }
}

/// What `GET /demo/accounts` answers on a demo site: the accounts and the
/// code every one of them signs in with.
@immutable
class DemoAccounts {
  const DemoAccounts({required this.code, required this.accounts});

  factory DemoAccounts.fromJson(Object? body) {
    final data = (body! as Map<String, Object?>)['data']! as Map<String, Object?>;
    return DemoAccounts(
      code: data['code'] as String? ?? '',
      accounts: [
        for (final item in data['accounts'] as List<Object?>? ?? const [])
          DemoAccount.fromJson(item! as Map<String, Object?>),
      ],
    );
  }

  final String code;
  final List<DemoAccount> accounts;
}

class DemoApi {
  const DemoApi(this._client);
  final ApiClient _client;

  /// The demo accounts for [app], or null where the site is not a demo
  /// (the server answers 404) or can't be reached: then nothing is shown.
  Future<DemoAccounts?> accountsFor(String app) async {
    final result = await _client.get(
      'demo/accounts',
      auth: false,
      query: {'app': app},
      decode: DemoAccounts.fromJson,
    );
    return switch (result) {
      Success(:final value) when value.accounts.isNotEmpty && value.code.isNotEmpty => value,
      _ => null,
    };
  }
}

final demoApiProvider = Provider<DemoApi>((ref) => DemoApi(ref.watch(apiClientProvider)));

/// The demo accounts an app's sign-in screen offers; null on real sites.
/// Never retried: a site that isn't a demo simply shows no panel.
final demoAccountsProvider = FutureProvider.family<DemoAccounts?, String>(
  (ref, app) async {
    try {
      return await ref.watch(demoApiProvider).accountsFor(app);
    } on Object {
      return null;
    }
  },
  retry: (_, _) => null,
);

/// "Demo accounts": one button per seeded account. Shown only on demo sites;
/// elsewhere it takes no space. A tap hands the account and the demo code to
/// [onPick], which fills the form in and signs in.
class DemoSignInPanel extends ConsumerWidget {
  const DemoSignInPanel({required this.app, required this.onPick, this.enabled = true, super.key});

  /// `restaurant`, `driver` or `customer`.
  final String app;
  final void Function(DemoAccount account, String code) onPick;
  final bool enabled;

  static IconData _icon(String role) => switch (role) {
    'driver' => Icons.two_wheeler_rounded,
    'customer' => Icons.person_rounded,
    'branch_staff' => Icons.soup_kitchen_rounded,
    'branch_manager' => Icons.storefront_rounded,
    _ => Icons.workspace_premium_rounded,
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final demo = ref.watch(demoAccountsProvider(app)).value;
    if (demo == null) return const SizedBox.shrink();

    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return Padding(
      padding: const EdgeInsets.only(top: 24),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: scheme.primary.withValues(alpha: 0.06),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: scheme.primary.withValues(alpha: 0.24)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Icon(Icons.auto_awesome_rounded, size: 18, color: scheme.primary),
                  const SizedBox(width: 8),
                  Expanded(child: Text('demo.title'.tr(), style: theme.textTheme.titleSmall)),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                'demo.hint'.tr(),
                style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final account in demo.accounts)
                    Tooltip(
                      message: '${account.name} · ${account.phone}',
                      child: ActionChip(
                        avatar: Icon(_icon(account.role), size: 18, color: scheme.primary),
                        label: Text(account.label),
                        onPressed: enabled ? () => onPick(account, demo.code) : null,
                      ),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
