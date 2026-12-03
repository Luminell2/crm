// File generated from Firebase project crm-cbbab configs.
// ignore_for_file: type=lint
import 'package:firebase_core/firebase_core.dart' show FirebaseOptions;
import 'package:flutter/foundation.dart' show TargetPlatform, defaultTargetPlatform, kIsWeb;

class DefaultFirebaseOptions {
  static FirebaseOptions get currentPlatform {
    if (kIsWeb) {
      return web;
    }
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
        return android;
      case TargetPlatform.iOS:
        return ios;
      default:
        throw UnsupportedError('DefaultFirebaseOptions are not supported for this platform.');
    }
  }

  static const FirebaseOptions web = FirebaseOptions(
    apiKey: 'AIzaSyBE6mdl1RY-Og5xLf9-_Y0bFa1_y2haMPE',
    appId: '1:184218832687:web:0ad1e13b41dfbcc03b5bda',
    messagingSenderId: '184218832687',
    projectId: 'crm-cbbab',
    authDomain: 'crm-cbbab.firebaseapp.com',
    storageBucket: 'crm-cbbab.firebasestorage.app',
  );

  static const FirebaseOptions android = FirebaseOptions(
    apiKey: 'AIzaSyDOkK516IQzkAen22QdtV3lnWnWITO6g8Q',
    appId: '1:184218832687:android:10c3f02491db6a5f3b5bda',
    messagingSenderId: '184218832687',
    projectId: 'crm-cbbab',
    storageBucket: 'crm-cbbab.firebasestorage.app',
  );

  static const FirebaseOptions ios = FirebaseOptions(
    apiKey: 'AIzaSyAL8Dcvdx4bGropMp3V-FOagI4Ez7UXOyU',
    appId: '1:184218832687:ios:27d6e7308c4480db3b5bda',
    messagingSenderId: '184218832687',
    projectId: 'crm-cbbab',
    storageBucket: 'crm-cbbab.firebasestorage.app',
    iosBundleId: 'kz.crm.crmTasks',
  );
}
