import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import 'app_routes.dart';

/// An unknown link: a calm message and the way back to the food court.
class NotFoundScreen extends StatelessWidget {
  const NotFoundScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      icon: Icons.explore_off_rounded,
      title: 'customer.not_found.title'.tr(),
      message: 'customer.not_found.message'.tr(),
      actionLabel: 'customer.not_found.home'.tr(),
      onAction: () => context.go(AppRoutes.foodCourt),
    );
  }
}
