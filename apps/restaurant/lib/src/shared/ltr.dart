import 'package:flutter/widgets.dart';

/// Forces left-to-right layout for [child]: phone numbers and codes read
/// LTR in Arabic too.
///
/// Lives in its own file because easy_localization re-exports intl's
/// `TextDirection`, which clashes with Flutter's in files importing both.
class Ltr extends StatelessWidget {
  const Ltr({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      Directionality(textDirection: TextDirection.ltr, child: child);
}

/// Left-to-right, for `TextField.textDirection` in files that can't name
/// Flutter's `TextDirection` (see [Ltr]).
const TextDirection kLtr = TextDirection.ltr;
