importScripts('https://www.gstatic.com/firebasejs/13.3.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/13.3.0/firebase-messaging-compat.js');

firebase.initializeApp({
  apiKey: 'AIzaSyBE6mdl1RY-Og5xLf9-_Y0bFa1_y2haMPE',
  authDomain: 'crm-cbbab.firebaseapp.com',
  projectId: 'crm-cbbab',
  storageBucket: 'crm-cbbab.firebasestorage.app',
  messagingSenderId: '184218832687',
  appId: '1:184218832687:web:0ad1e13b41dfbcc03b5bda',
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage((payload) => {
  if (payload.notification) {
    return;
  }
  const title = payload.data?.title || 'CRM · Задачи';
  const body = payload.data?.body || '';
  self.registration.showNotification(title, {
    body,
    icon: '/icons/Icon-192.png',
    data: payload.data || {},
  });
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const data = event.notification.data || {};
  const taskId = data.task_id || data.FCM_MSG?.data?.task_id;
  const targetPath = taskId ? `/#/tasks/${taskId}` : '/';
  const targetUrl = new URL(targetPath, self.location.origin).href;

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client) {
          client.focus();
          if ('navigate' in client && taskId) {
            return client.navigate(targetUrl);
          }
          return client;
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    }),
  );
});
