import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';

/// What to show the user for [failure]: the server's localised message when
/// it sent one, otherwise the friendly generic text for its type.
String failureText(AppFailure failure) => failure.serverMessage ?? failure.messageKey.tr();
