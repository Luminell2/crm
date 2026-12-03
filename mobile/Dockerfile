# syntax=docker/dockerfile:1
# Flutter web build served by nginx. Mobile (APK/IPA) builds run in CI separately.

ARG FLUTTER_IMAGE=ghcr.io/cirruslabs/flutter:3.44.0
FROM ${FLUTTER_IMAGE} AS build
WORKDIR /app
COPY pubspec.yaml pubspec.lock ./
RUN flutter pub get
COPY . .
# Absolute URL (https://api.example.com/api) or a path (/api) resolved against the page origin.
ARG API_BASE_URL=/api
ARG FIREBASE_WEB_VAPID_KEY=""
RUN flutter build web --release --dart-define=API_BASE_URL=${API_BASE_URL} --dart-define=FIREBASE_WEB_VAPID_KEY=${FIREBASE_WEB_VAPID_KEY}

FROM nginx:1.29-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/build/web /usr/share/nginx/html
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=3s CMD wget -qO- http://127.0.0.1:8080/healthz || exit 1
