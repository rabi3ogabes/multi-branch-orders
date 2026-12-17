import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../shell/app_routes.dart';

/// "Start a new cart?" when adding from a second brand. True clears the
/// current cart. False (or no navigator yet) keeps it.
Future<bool> showCartSwitchDialog(String? currentBrand, String nextBrand) async {
  final context = rootNavigatorKey.currentContext;
  if (context == null) return false;
  final answer = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      icon: const Icon(Icons.shopping_bag_outlined),
      title: Text('customer.cart_switch.title'.tr()),
      content: Text(
        currentBrand == null
            ? 'customer.cart_switch.message_generic'.tr(args: [nextBrand])
            : 'customer.cart_switch.message'.tr(args: [currentBrand, nextBrand]),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(dialogContext).pop(false),
          child: Text('customer.cart_switch.keep'.tr()),
        ),
        FilledButton(
          onPressed: () => Navigator.of(dialogContext).pop(true),
          child: Text('customer.cart_switch.clear'.tr()),
        ),
      ],
    ),
  );
  return answer ?? false;
}
