import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../data/json.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';

@immutable
class CachedSession {
  const CachedSession({required this.user, required this.branches});

  final SessionUser user;
  final List<StaffBranch> branches;
}

/// The last known user and branches, so a tablet that restarts without
/// network goes straight back to its board. Plus the remembered branch.
class SessionCache {
  const SessionCache(this._store);

  final KeyValueStore _store;

  Future<CachedSession?> read() async {
    try {
      final rawUser = await _store.read(StoreKeys.sessionUser);
      final rawBranches = await _store.read(StoreKeys.sessionBranches);
      if (rawUser == null || rawBranches == null) return null;
      return CachedSession(
        user: SessionUser.fromJson(jsonObject(jsonDecode(rawUser))),
        branches: [
          for (final b in jsonList(jsonDecode(rawBranches))) StaffBranch.fromJson(b),
        ],
      );
    } on Object catch (error) {
      debugPrint('SessionCache: ignoring unreadable cache: $error');
      return null;
    }
  }

  Future<void> write(SessionUser user, List<StaffBranch> branches) async {
    try {
      await _store.write(StoreKeys.sessionUser, jsonEncode(user.toJson()));
      await _store.write(
        StoreKeys.sessionBranches,
        jsonEncode([for (final b in branches) b.toJson()]),
      );
    } on Object catch (error) {
      debugPrint('SessionCache: could not save: $error');
    }
  }

  /// Forgets the user and branches. The remembered branch id stays: the
  /// next person signing in on this tablet most likely works there too.
  Future<void> clear() async {
    try {
      await _store.delete(StoreKeys.sessionUser);
      await _store.delete(StoreKeys.sessionBranches);
    } on Object catch (error) {
      debugPrint('SessionCache: could not clear: $error');
    }
  }

  Future<int?> rememberedBranchId() async {
    try {
      return int.tryParse(await _store.read(StoreKeys.rememberedBranchId) ?? '');
    } on Object {
      return null;
    }
  }

  Future<void> rememberBranch(int id) async {
    try {
      await _store.write(StoreKeys.rememberedBranchId, '$id');
    } on Object catch (error) {
      debugPrint('SessionCache: could not remember branch: $error');
    }
  }
}
