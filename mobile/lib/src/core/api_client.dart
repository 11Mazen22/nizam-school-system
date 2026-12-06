import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';

/// A server rejection: the JSON `error` code plus the HTTP status.
class ApiFailure implements Exception {
  ApiFailure(this.code, this.status);

  final String code;
  final int status;

  bool get isUnauthorized => status == 401;
  bool get isNetwork => status == 0;

  @override
  String toString() => 'ApiFailure($code, $status)';
}

/// The transport the repositories and the sync engine talk to. Keeping it an
/// interface lets tests drive the real sync engine against scripted answers.
abstract class ApiTransport {
  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query});
  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]);
}

/// Dio implementation. Every response is the platform envelope
/// `{ok: true, ...}` or `{ok: false, error: code}`; anything else is a
/// failure. The bearer token is attached per request from the session.
class DioApiClient implements ApiTransport {
  DioApiClient({
    required Future<String?> Function() baseUrl,
    required Future<String?> Function() token,
    void Function()? onUnauthorized,
    Dio? dio,
  })  : _baseUrl = baseUrl,
        _token = token,
        _onUnauthorized = onUnauthorized,
        _dio = dio ?? Dio();

  final Future<String?> Function() _baseUrl;
  final Future<String?> Function() _token;
  final void Function()? _onUnauthorized;
  final Dio _dio;

  @override
  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query}) =>
      _send('GET', path, query: query);

  @override
  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) =>
      _send('POST', path, body: body);

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Map<String, dynamic>? body,
  }) async {
    final base = await _baseUrl();
    if (base == null || base.isEmpty) {
      throw ApiFailure('no_server', 0);
    }
    final token = await _token();
    try {
      final response = await _dio.request<dynamic>(
        '$base$path',
        queryParameters: query,
        data: body == null ? null : jsonEncode(body),
        options: Options(
          method: method,
          headers: {
            'Accept': 'application/json',
            if (body != null) 'Content-Type': 'application/json',
            if (token != null && token.isNotEmpty)
              'Authorization': 'Bearer $token',
          },
          responseType: ResponseType.json,
          validateStatus: (_) => true,
          sendTimeout: const Duration(seconds: 20),
          receiveTimeout: const Duration(seconds: 30),
        ),
      );
      return _decode(response.statusCode ?? 0, response.data);
    } on DioException catch (e) {
      if (e.response != null) {
        return _decode(e.response!.statusCode ?? 0, e.response!.data);
      }
      throw ApiFailure('network', 0);
    }
  }

  Map<String, dynamic> _decode(int status, dynamic data) {
    Map<String, dynamic>? body;
    if (data is Map<String, dynamic>) {
      body = data;
    } else if (data is String && data.isNotEmpty) {
      try {
        final decoded = jsonDecode(data);
        if (decoded is Map<String, dynamic>) body = decoded;
      } on FormatException {
        body = null;
      }
    }
    if (body == null) {
      throw ApiFailure('bad_response', status);
    }
    if (body['ok'] == true) {
      return body;
    }
    final code = (body['error'] ?? 'unknown').toString();
    if (status == 401) {
      _onUnauthorized?.call();
    }
    throw ApiFailure(code, status);
  }
}