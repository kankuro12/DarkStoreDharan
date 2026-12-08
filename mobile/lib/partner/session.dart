import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api.dart';

/// Sign-in state for the vendor and rider apps. [kind] is the API prefix: `vendor` or `rider`.
///
/// The token is kept on the phone; a 401 from any call signs the user out.
class PartnerSession extends ChangeNotifier {
  PartnerSession(this.api, this.prefs, this.kind);

  final Api api;
  final SharedPreferences prefs;
  final String kind;

  String? _token;
  Map<String, dynamic>? profile;
  bool loading = true;
  String? startupError;

  String get _tokenKey => '${kind}_token_v1';

  bool get signedIn => _token != null && profile != null;
  bool get approved => profile?['approved'] == true;
  String get name => profile?['name']?.toString() ?? '';

  Future<void> init() async {
    loading = true;
    startupError = null;
    notifyListeners();

    _token = prefs.getString(_tokenKey);
    if (_token != null) {
      try {
        await refreshProfile(notify: false);
      } on ApiException catch (e) {
        if (e.statusCode != 401) startupError = e.message;
      }
    }

    loading = false;
    notifyListeners();
  }

  Future<void> login(String login, String password) async {
    final body = await api.request('POST', '/$kind/login', body: {
      'login': login.trim(),
      'password': password,
      'device_name': 'android',
    });
    _token = body['token'].toString();
    profile = (body[kind] as Map).cast<String, dynamic>();
    await prefs.setString(_tokenKey, _token!);
    notifyListeners();
  }

  /// Creates the account (phone already verified with a texted code) and signs straight in.
  Future<void> signup(Map<String, dynamic> fields) async {
    final body = await api.request('POST', '/$kind/signup', body: {...fields, 'device_name': 'android'});
    _token = body['token'].toString();
    profile = (body[kind] as Map).cast<String, dynamic>();
    await prefs.setString(_tokenKey, _token!);
    notifyListeners();
  }

  Future<Map<String, dynamic>> signupOptions() => api.request('GET', '/$kind/signup/options');

  Future<String> sendSignupCode(String phone) async {
    final body = await api.request('POST', '/$kind/signup/code', body: {'phone': phone.trim()});
    return body['message']?.toString() ?? 'Code sent.';
  }

  Future<void> refreshProfile({bool notify = true}) async {
    final body = await call('GET', '/me');
    profile = (body[kind] as Map).cast<String, dynamic>();
    if (notify) notifyListeners();
  }

  void updateProfile(Map<String, dynamic> next) {
    profile = next;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      if (_token != null) await api.request('POST', '/$kind/logout', token: _token);
    } catch (_) {
      // Signing out locally is what matters; the server token expires with the account anyway.
    }
    await _clear();
  }

  Future<void> _clear() async {
    _token = null;
    profile = null;
    await prefs.remove(_tokenKey);
    notifyListeners();
  }

  /// Auth header for loading the account's own document images.
  Map<String, String> get authHeaders => {if (_token != null) 'Authorization': 'Bearer $_token'};

  String url(String path) => api.url('/$kind$path');

  Future<Map<String, dynamic>> upload(String path, Map<String, String> fields, Map<String, String> files) async {
    try {
      return await api.upload('/$kind$path', fields: fields, files: files, token: _token);
    } on ApiException catch (e) {
      if (e.statusCode == 401) await _clear();
      rethrow;
    }
  }

  Future<String> sendPasswordCode(String phone) async {
    final body = await api.request('POST', '/$kind/password/code', body: {'phone': phone.trim()});
    return body['message']?.toString() ?? 'Code sent.';
  }

  Future<String> resetPassword(Map<String, dynamic> fields) async {
    final body = await api.request('POST', '/$kind/password/reset', body: fields);
    return body['message']?.toString() ?? 'Password changed.';
  }

  /// Signed-in call under `/api/<kind>`. Signs out when the server rejects the token.
  Future<Map<String, dynamic>> call(String method, String path, {Map<String, dynamic>? body, Map<String, String>? query}) async {
    try {
      return await api.request(method, '/$kind$path', body: body, query: query, token: _token);
    } on ApiException catch (e) {
      if (e.statusCode == 401) await _clear();
      if (e.code == 'not_approved' && profile != null) {
        // Approval was withdrawn while signed in: fall back to the status screen.
        profile = {...profile!, 'approved': false};
        notifyListeners();
      }
      rethrow;
    }
  }
}
