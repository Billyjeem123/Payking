importScripts('https://www.gstatic.com/firebasejs/9.0.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/9.0.0/firebase-messaging-compat.js');

firebase.initializeApp({
    apiKey: "AIzaSyDRjIPK9TDzJtFVF0hDrDwJyVcfMPMEZEs",
    authDomain: "reoncash.firebaseapp.com",
    projectId: "reoncash",
    storageBucket: "reoncash.firebasestorage.app",
    messagingSenderId: "534983167769",
    appId: "1:534983167769:web:c13ec3689893339d39ff88",
    measurementId: "G-SH1R1NFWHK"
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage((payload) => {
    console.log('[firebase-messaging-sw.js] Received background message ', payload);
    const { title, body, icon } = payload.notification;

    self.registration.showNotification(title, {
        body: body,
        icon: icon || '/favicon.ico'
    });
});
