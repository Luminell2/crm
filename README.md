<img src="assets/icon.svg" width="64" height="64" alt="">

# CRM · Задачи

Постановка и контроль задач сотрудников: админка для руководителей, мобильное/веб-приложение для сотрудников, уведомления и напоминания о дедлайнах.

| Часть | Технологии | Папка |
| --- | --- | --- |
| Backend + REST API | Laravel 13, Sanctum (токены), PostgreSQL, Redis (очереди/кэш) | `backend/` |
| Админка | FilamentPHP 5 (модуль внутри Laravel, `/admin`) | `backend/app/Filament` |
| Клиент сотрудника | Flutter 3.44 (Android, iOS, Web) | `mobile/` |
| Файлы | MinIO (S3) | — |
| Инфраструктура | Docker, GitLab CI, Portainer | `docker-compose.yml`, `.gitlab-ci.yml`, `deploy/` |

## Возможности

**Создание задачи** (админка Filament и Flutter для руководителя): название, подробное описание, ответственный сотрудник, дата и время выполнения, приоритет (низкий / средний / высокий / срочный), файлы и скриншоты (хранятся в MinIO). Руководитель правит задачу там же: в админке или кнопкой «Изменить» в карточке задачи во Flutter.

**Личный кабинет сотрудника** (Flutter): вход под своим логином; вкладки «Мои» и «Общие»; «Принять в работу»; смена статуса (в работе → на проверке → выполнена); комментарии; прикрепление результата выполнения.

**Уведомления** (в приложении, push-уведомления через Firebase Cloud Messaging HTTP v1, в колокольчике админки для руководителей + e-mail через очередь):

| Событие | Кому | Когда |
| --- | --- | --- |
| Назначение задачи (и переназначение, в т.ч. из админки) | ответственному | сразу |
| Общая задача команды | всем участникам команды | сразу |
| Дедлайн завтра | ответственному | накануне, с `REMINDER_HOUR` (09:00) |
| Дедлайн сегодня | ответственному | в день дедлайна, с `REMINDER_HOUR` |
| Задача просрочена | ответственному | сразу после дедлайна |
| Задача не выполнена вовремя | руководителю сотрудника, лиду команды, постановщику | сразу после дедлайна |
| Смена статуса, новый комментарий | постановщику / участникам | сразу (только в приложении) |

Напоминания шлёт команда `tasks:send-reminders` (планировщик, каждые 5 минут). Если срок раньше `REMINDER_HOUR`, напоминание «сегодня» приходит за 2 часа до срока. Каждое напоминание отправляется один раз. «Завтра» и «сегодня» отправятся снова при смене срока или ответственного, «просрочена» — только при смене срока. Выполненные и отменённые задачи напоминаний не получают. Часовой пояс — `APP_TIMEZONE` (по умолчанию `Asia/Almaty`).

### Роли и видимость

- **Сотрудник** видит задачи, где он ответственный, и общие задачи своих команд (без ответственного). Общую задачу забирает тот, кто первым нажмёт «Принять». Статусы сотруднику доступны только «в работе», «на проверке» и «выполнена». Отменённую задачу он не переоткроет. Файлы загружает только как «результат».
- **Руководитель** видит задачи, которые поставил сам, задачи своих подчинённых (`manager_id`) и команд, которыми руководит. Создаёт задачи и входит в админку. Править, отменять и удалять может только задачи, за которые отвечает: поставленные им, задачи подчинённых и задачи своих команд. Если руководитель сам исполнитель задачи, у него права сотрудника.
- **Администратор** видит всё, управляет сотрудниками и командами (состав команд влияет на видимость задач, поэтому команды редактирует только он) и может удалять задачи безвозвратно.

Одни и те же правила (`Task::scopeVisibleTo` + `TaskPolicy`) действуют в API, админке (включая массовые действия) и при скачивании файлов. Отключённый сотрудник сразу теряет доступ: его токены отзываются. Файлы отдаются только через приложение, MinIO наружу не открыт. Изображения PNG/JPEG/GIF/WebP показываются в браузере, остальные файлы, включая SVG, отдаются на скачивание с `nosniff` и CSP `sandbox`. Пути загрузок из админки проверяются на сервере, после чего файл переносится в папку своей задачи.

## Быстрый старт (локально)

Нужен только Docker.

```bash
cp backend/.env.example backend/.env
docker compose build
docker compose run --rm --no-deps app composer install      # vendor/ + ассеты Filament
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d
docker compose exec app php artisan migrate --seed
```

| Сервис | Адрес |
| --- | --- |
| Админка | http://localhost:8088/admin |
| API | http://localhost:8088/api |
| Mailpit (письма) | http://localhost:8025 |
| MinIO console | http://localhost:9001 (`crm` / `crm-secret-key`) |

Порты переопределяются переменными `APP_PORT`, `MAILPIT_PORT`, `MINIO_PORT`, `MINIO_CONSOLE_PORT`, `DB_FORWARD_PORT`.

Демо-пользователи (пароль у всех `password`): `admin@crm.local`, `manager@crm.local` (руководитель), `ivan@crm.local`, `maria@crm.local` (сотрудники команды «Отдел разработки»).

### Flutter

```bash
cd mobile
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://localhost:8088/api
# Android-эмулятор видит хост как 10.0.2.2:
flutter run -d emulator-5554 --dart-define=API_BASE_URL=http://10.0.2.2:8088/api
```

Без локального Flutter SDK веб-версию можно собрать в Docker: `docker build --build-arg API_BASE_URL=http://localhost:8088/api -t crm-web mobile && docker run -p 8081:8080 crm-web`.

## Тесты и проверки

```bash
# backend: 48 тестов (API, видимость, workflow, напоминания, админка) + стиль
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test

# Flutter: модели, API-клиент, виджет-тесты входа и принятия задачи
cd mobile && dart format --output=none --set-exit-if-changed lib test && flutter analyze && flutter test

# контрактный тест Flutter-клиента против запущенного backend с демо-данными
flutter test test/live_api_test.dart --dart-define=LIVE_API_URL=http://localhost:8088/api
```

## API (кратко)

Все запросы, кроме входа, с заголовком `Authorization: Bearer <token>`.

| Метод | Путь | Назначение |
| --- | --- | --- |
| POST | `/api/auth/login` | `email`, `password` → `token`, `user` |
| GET / POST | `/api/auth/me`, `/api/auth/logout` | профиль / выход |
| GET | `/api/tasks?scope=mine\|shared\|created\|all&status=&priority=&overdue=1&search=` | список (пагинация) |
| POST | `/api/tasks` | создать (руководитель), multipart с `attachments[]` |
| GET / PATCH / DELETE | `/api/tasks/{id}` | карточка с файлами, комментариями и `permissions` / правка / удаление |
| POST | `/api/tasks/{id}/accept` | принять в работу |
| PATCH | `/api/tasks/{id}/status` | `status`: `new`, `in_progress`, `on_review`, `done`, `cancelled` |
| GET / POST | `/api/tasks/{id}/comments` | комментарии |
| POST | `/api/tasks/{id}/attachments` | `files[]`, `kind=result\|attachment` |
| GET / DELETE | `/api/attachments/{id}/download`, `/api/attachments/{id}` | скачать / удалить |
| GET | `/api/users`, `/api/teams` | справочники для формы задачи |
| GET / POST | `/api/notifications`, `/api/notifications/{id}/read`, `/api/notifications/read-all` | лента уведомлений |
| POST / DELETE | `/api/device-tokens` | регистрация / удаление FCM-токена устройства (`android \| ios \| web`) |

`due_at` принимается в ISO-8601 с часовым поясом и хранится во времени `APP_TIMEZONE`. В каждом файле есть `signed_url` — ссылка на 10 минут без токена, её открывает браузер или `url_launcher`. Вход ограничен: 10 попыток в минуту на пару логин + IP.

## CI/CD (GitLab → Portainer)

Пайплайн `.gitlab-ci.yml`:

1. **test**: `backend:test` (сборка стадии `test` из Dockerfile, Pint, PHPUnit), `mobile:test` (format, analyze, test).
2. **build** (ветка по умолчанию и теги): образы `backend` и `web` в GitLab Container Registry с тегами `<sha>` и `latest` (или имя тега). `android:apk` собирается на тегах, а на main запускается вручную.
3. **deploy**: вызов webhook стека Portainer (GitOps), Portainer заново скачивает образы `latest` и пересоздаёт контейнеры.

Раннеру нужен Docker executor в privileged-режиме (docker:dind). Переменные CI/CD:

| Переменная | Пример |
| --- | --- |
| `WEB_API_BASE_URL` | `https://api.crm.example.com/api` |
| `FIREBASE_WEB_VAPID_KEY` | Web Push certificate key из Firebase (опционально, для web-пушей) |
| `PORTAINER_WEBHOOK_URL` | URL webhook стека (masked, protected) |

Для push-уведомлений в Portainer (Environment variables стека из `deploy/stack.env.example`) задаются `FIREBASE_PROJECT_ID` и `FIREBASE_CREDENTIALS_JSON` (JSON сервисного аккаунта Firebase, например в base64 одной строкой: `base64 < firebase-adminsdk.json | tr -d '\n'`), а локально — `FIREBASE_CREDENTIALS=storage/app/private/firebase-credentials.json`. Проверить подключение можно командой `php artisan fcm:check`.

### Развёртывание в Portainer

1. Registries: добавить GitLab Container Registry (deploy token с `read_registry`).
2. Stacks → Add stack → **Repository**: URL этого репозитория, compose path `deploy/portainer-stack.yml`.
3. В **GitOps updates** выбрать механизм **Webhook** и включить **Re-pull image**. Полученный URL записать в `PORTAINER_WEBHOOK_URL` в GitLab. В документации Portainer это описано для Git-стеков без пометки о редакции, а webhook стека из web-редактора помечен как Business Edition. Проверьте, что пункт есть в вашей версии.
4. Заполнить Environment variables из `deploy/stack.env.example`: `APP_KEY` (получить через `docker run --rm --entrypoint "" <registry>/backend php artisan key:generate --show`), пароли БД и MinIO, SMTP, домены.
5. Поставить перед стеком reverse-proxy с TLS: `crm.example.com` → `web:8080`, `api.crm.example.com` → `app:8080`. В `TRUSTED_PROXIES` указать адрес или подсеть прокси и не открывать `APP_PORT` наружу в обход прокси.

Миграции применяются автоматически при старте контейнера `app`. Первого администратора можно создать так: `docker exec -it <app> php artisan tinker`, затем `User::create([...'role' => 'admin'])`, или сидером на тестовом стенде.

## Интерфейс

Приложение и админка оформлены в одной системе: светлый фон, бирюзовый акцент `#0d7480`, шрифт Onest (кириллица) и JetBrains Mono для номеров. Шрифты лежат в репозитории под лицензией OFL (`mobile/assets/fonts`, `backend/public/fonts/onest`), CDN шрифтов не нужен. Список задач сгруппирован по срокам: «Просрочено», «Сегодня», «Завтра», «Позже», «Закрытые». На планшете и в браузере навигация уходит в боковую панель, контент держит читаемую ширину.

Веб-сборка Flutter отдаётся с `Cache-Control: no-cache`: у её файлов нет хэша в имени, и с долгим кэшем браузеры оставались бы на старой версии после деплоя.

## Что не сделано / на что обратить внимание

- **Web Push и iOS APNs для FCM.** Клиент и бэкенд FCM настроены (`google-services.json`, `GoogleService-Info.plist`, `firebase_options.dart`, `firebase-messaging-sw.js`, `FcmChannel`), для пушей в браузере нужно передать `FIREBASE_WEB_VAPID_KEY` в сборку `web`, а для реальных iPhone — загрузить APNs Auth Key (`.p8`) из Apple Developer в Firebase → Cloud Messaging.
- **Образ MinIO.** Официальные `minio/minio` больше не публикуются на Docker Hub, поэтому используется закреплённая версия community-сборки `pgsty/minio`. Её можно заменить своим зеркалом через `MINIO_IMAGE` / `MC_IMAGE`.
- Токен во Flutter хранится в `shared_preferences`. Для повышенных требований стоит перейти на `flutter_secure_storage`.
- Сборка релизного APK подписывается debug-ключом шаблона Flutter. Для публикации нужен свой keystore.
- Тесты backend идут на SQLite, а там `lockForUpdate` при «Принять» ничего не блокирует. Защиту от гонки на PostgreSQL проверяли только чтением кода.
- Если создание задачи откатилось после загрузки файлов в S3, объекты остаются в бакете. То же с брошенными загрузками админки в `tasks/uploads`. Для их уборки можно настроить lifecycle-правило MinIO.
