import 'package:geocoding/geocoding.dart' as geo;
import 'package:geolocator/geolocator.dart';

/// The shopper's current position, plus a best-effort street/area from the OS geocoder.
class PinnedLocation {
  PinnedLocation({required this.latitude, required this.longitude, this.street, this.area});

  final double latitude;
  final double longitude;
  final String? street;
  final String? area;
}

enum LocationFix { none, turnOnGps, openAppSettings }

class LocationProblem implements Exception {
  LocationProblem(this.message, [this.fix = LocationFix.none]);

  final String message;
  final LocationFix fix;

  @override
  String toString() => message;
}

/// Asks for location permission only when called (from the checkout button), never at launch.
Future<PinnedLocation> currentLocation() async {
  if (!await Geolocator.isLocationServiceEnabled()) {
    throw LocationProblem('Location is off. Turn it on to pin your address.', LocationFix.turnOnGps);
  }

  var permission = await Geolocator.checkPermission();
  if (permission == LocationPermission.denied) {
    permission = await Geolocator.requestPermission();
  }
  if (permission == LocationPermission.denied) {
    throw LocationProblem('Location permission was not given. You can still type your address.');
  }
  if (permission == LocationPermission.deniedForever) {
    throw LocationProblem('Location is blocked for DarkStore. Allow it in app settings to pin your address.', LocationFix.openAppSettings);
  }

  final Position position;
  try {
    position = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 20)),
    );
  } catch (_) {
    final last = await Geolocator.getLastKnownPosition();
    if (last == null) throw LocationProblem('Couldn\'t get a GPS fix. Step near a window and try again.');
    return _withAddress(last.latitude, last.longitude);
  }
  return _withAddress(position.latitude, position.longitude);
}

Future<PinnedLocation> _withAddress(double lat, double lng) async {
  String? street;
  String? area;
  try {
    final marks = await geo.Geocoding().placemarkFromCoordinates(lat, lng);
    if (marks.isNotEmpty) {
      final m = marks.first;
      street = _firstFilled([m.street, m.thoroughfare, m.name]);
      area = _firstFilled([m.subLocality, m.locality]);
    }
  } catch (_) {
    // Reverse geocoding is a nicety; the coordinates are what the rider needs.
  }
  return PinnedLocation(latitude: lat, longitude: lng, street: street, area: area);
}

String? _firstFilled(List<String?> values) {
  for (final v in values) {
    final t = v?.trim();
    // Android often returns a bare plus code (e.g. "R7Q6+3F") as the name; skip those.
    if (t != null && t.isNotEmpty && !RegExp(r'^[A-Z0-9]{4,}\+[A-Z0-9]{2,}').hasMatch(t)) return t;
  }
  return null;
}

Future<void> openFix(LocationFix fix) async {
  switch (fix) {
    case LocationFix.turnOnGps:
      await Geolocator.openLocationSettings();
    case LocationFix.openAppSettings:
      await Geolocator.openAppSettings();
    case LocationFix.none:
      break;
  }
}
