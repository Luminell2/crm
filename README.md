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
| Push-уведомления | Firebase Cloud Messaging (HTTP v1) | `backend/app/Services/FcmClient.php`, `mobile/lib/services/push_service.dart` |

## Скриншоты

**Приложение (Flutter, веб/планшет)**

| Вход | Список задач руководителя |
| --- | --- |
| ![Вход](docs/screenshots/app-login.png) | ![Список задач](docs/screenshots/app-tasks.png) |
| **Карточка задачи** | **Новая задача** |
| ![Карточка задачи](docs/screenshots/app-task.png) | ![Новая задача](docs/screenshots/app-new-task.png) |

**Телефон (сотрудник)**

<p>
  <img src="docs/screenshots/mobile-tasks.png" width="260" alt="Мои задачи">
  &nbsp;
  <img src="docs/screenshots/mobile-notifications.png" width="260" alt="Уведомления">
</p>

**Админка (Filament)**

| Инфопанель | Список задач |
| --- | --- |
| ![Админка: инфопанель](docs/screenshots/admin-dashboard.png) | ![Админка: задачи](docs/screenshots/admin-tasks.png) |
| **Колокольчик уведомлений** | |
| ![Админка: уведомления](docs/screenshots/admin-bell.png) | |

## Как это работает

```mermaid
flowchart LR
  subgraph clients["Клиенты"]
    F["Flutter<br/>Android · iOS · Web"]
    A["Админка Filament<br/>/admin"]
  end
  subgraph Backend["Laravel (контейнер app)"]
    API["REST API<br/>Sanctum"]
    OBS["TaskObserver<br/>+ TaskWorkflow"]
    N["TaskNotification"]
  end
  Q["queue<br/>(Redis)"]
  S["scheduler<br/>каждые 5 мин"]
  DB[(PostgreSQL)]
  M[(MinIO S3)]
  FCM["Firebase<br/>Cloud Messaging"]
  MAIL["SMTP"]

  F -->|Bearer token| API
  A --> OBS
  API --> OBS
  API --> DB
  API -->|файлы| M
  OBS --> N
  S -->|tasks:send-reminders| N
  N -->|ShouldQueue| Q
  Q -->|database| DB
  Q -->|mail| MAIL
  Q -->|push| FCM
  FCM --> F
```

**Жизненный цикл задачи**

1. Руководитель создаёт задачу в админке или во Flutter: ответственный или команда, срок, приоритет, файлы. Файлы уходят в MinIO в папку задачи, в БД сохраняется только путь.
2. `TaskObserver` замечает создание или смену ответственного и рассылает уведомление «Назначена задача» исполнителю. Если задача общая, то «Общая задача команды» всем участникам.
3. Сотрудник открывает задачу (по push, из ленты или из списка), нажимает «Принять в работу» (`POST /api/tasks/{id}/accept`), потом двигает статус: в работе → на проверке → выполнена. `TaskWorkflow` проверяет допустимость перехода, отметки времени (`accepted_at`, `completed_at`) ставятся сами.
4. Смена статуса приходит постановщику, новый комментарий — остальным участникам задачи: в приложении, push и в колокольчике админки.
5. Планировщик раз в 5 минут запускает `tasks:send-reminders`: напоминания «завтра» и «сегодня», уведомления о просрочке исполнителю и руководителю. Каждое напоминание отправляется один раз, отметки об отправке хранятся в самой задаче.

**Как доставляется уведомление**

Каждое уведомление — класс-наследник `TaskNotification` с `ShouldQueue`, так что запрос пользователя не ждёт отправки. Воркер `queue` раскладывает его по каналам:

| Канал | Где видно | Условие |
| --- | --- | --- |
| `database` | лента «Уведомления» во Flutter, колокольчик Filament | всегда |
| `mail` | почта (локально — Mailpit) | назначение, общая задача, дедлайны и просрочка (не статусы и комментарии) |
| `FcmChannel` | системный push на телефоне / в браузере | у пользователя есть зарегистрированное устройство и настроен Firebase |

**Push-уведомления (FCM)**

1. После входа приложение спрашивает разрешение на уведомления, получает FCM-токен устройства и отправляет его в `POST /api/device-tokens` (`android | ios | web`). При обновлении токена он перерегистрируется, при выходе удаляется (передаётся в `POST /api/auth/logout`).
2. Бэкенд подписывает JWT ключом сервисного аккаунта, меняет его на OAuth-токен Google (кэшируется до истечения) и шлёт сообщение в FCM HTTP v1 на каждое устройство пользователя. Сторонний SDK не нужен.
3. В сообщении есть `task_id`. Нажатие на push открывает карточку задачи, а если приложение открыто, внизу появляется сообщение с кнопкой «Открыть» и обновляется счётчик непрочитанных.
4. Токены, которые FCM вернул как `UNREGISTERED` или невалидные, удаляются сами. При временной ошибке задача очереди повторяется, но только если не дошло ни до одного устройства, чтобы не было дублей.

Проверить настройку Firebase: `docker compose exec app php artisan fcm:check`.

## Возможности

**Создание задачи** (админка Filament и Flutter для руководителя): название, подробное описание, ответственный сотрудник или команда, дата и время выполнения (во Flutter — с быстрыми вариантами «Сегодня/Завтра 18:00», «Через 3 дня», «Через неделю»), приоритет (низкий / средний / высокий / срочный), файлы и скриншоты (хранятся в MinIO). Руководитель правит задачу там же: в админке или кнопкой «Изменить» в карточке задачи во Flutter.

**Личный кабинет сотрудника** (Flutter): вход под своим логином; вкладки «Мои» и «Общие»; поиск по названию; «Принять в работу»; в карточке задачи — схема этапов и одна кнопка следующего шага («Взять в работу» → «Отправить на проверку» → «Отметить выполненной»), остальные статусы в меню «Другой статус»; комментарии; прикрепление результата выполнения. На широком экране список задач показывается таблицей.

**Инфопанель руководителя** (Filament): карточки «Открытые», «Просрочены», «На проверке», «Общие, не взяты», «Выполнено» (за 7 дней) — каждая открывает нужную вкладку списка задач; таблица «Требуют внимания» (просроченные, со сроком в ближайшие сутки и ждущие проверки).

**Уведомления** (в приложении, push-уведомления через Firebase Cloud Messaging HTTP v1, в колокольчике админки для руководителей + e-mail через очередь):

| Событие | Кому | Когда |
| --- | --- | --- |
| Назначение задачи (и переназначение, в т.ч. из админки) | ответственному | сразу |
| Общая задача команды | всем участникам команды | сразу |
| Дедлайн завтра | ответственному | накануне, с `REMINDER_HOUR` (09:00) |
| Дедлайн сегодня | ответственному | в день дедлайна, с `REMINDER_HOUR` |
| Задача просрочена | ответственному | сразу после дедлайна |
| Задача не выполнена вовремя | руководителю сотрудника, лиду команды, постановщику | сразу после дедлайна |
| Смена статуса, новый комментарий | постановщику / участникам | сразу (в приложении и push, без e-mail) |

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

**Демо-пользователи** *(пароль у всех: `password`)*:
- **Админка (`http://localhost:8088/admin`):**
  - `admin@crm.local` / `password` *(администратор)*
  - `manager@crm.local` / `password` *(руководитель)*
- **Клиент Flutter (`http://localhost:8081`):**
  - `ivan@crm.local` / `password` *(сотрудник)*
  - `maria@crm.local` / `password` *(сотрудник)*
  - *(под `admin@crm.local` и `manager@crm.local` сюда тоже можно войти)*

### Flutter

```bash
cd mobile
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://localhost:8088/api
# Android-эмулятор видит хост как 10.0.2.2:
flutter run -d emulator-5554 --dart-define=API_BASE_URL=http://10.0.2.2:8088/api
```

Без локального Flutter SDK веб-версию можно собрать в Docker: `docker build --build-arg API_BASE_URL=http://localhost:8088/api -t crm-web mobile && docker run -d --name crm-web -p 8081:8080 crm-web`.

#### Открыть с телефона по Wi-Fi

Чтобы проверить мобильный интерфейс на реальном телефоне (без установки Xcode / Android Studio), телефон и компьютер должны быть в одной сети Wi-Fi:

1. Узнайте локальный IP компьютера:
   - macOS: `ipconfig getifaddr en0`
   - Linux: `hostname -I | awk '{print $1}'`
   - Windows: `ipconfig` (строка `IPv4 Address`)
2. Соберите `crm-web`, указав этот IP вместо `localhost` (на телефоне `localhost` указывает на сам телефон):
   ```bash
   LAN_IP=192.168.0.106 # подставьте свой IP
   docker build --build-arg API_BASE_URL=http://${LAN_IP}:8088/api -t crm-web mobile
   docker rm -f crm-web 2>/dev/null || true
   docker run -d --name crm-web -p 8081:8080 crm-web
   ```
3. Откройте на телефоне `http://<IP_КОМПЬЮТЕРА>:8081` и войдите под любым демо-аккаунтом (например, `ivan@crm.local` / `password`). В Safari или Chrome можно нажать «На экран Домой», чтобы открыть клиент на весь экран как приложение.

> По локальному HTTP (не HTTPS и не `localhost`) браузеры отключают WebCrypto, поэтому токен сессии хранится в памяти вкладки до её обновления. На продакшене по HTTPS токен сохраняется в защищённом хранилище.

## Тесты и проверки

```bash
# backend: 71 SQLite-тест (API, видимость, поиск, workflow, напоминания, админка, FCM, откат S3, MCP) + стиль
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test

# конкурентный lockForUpdate при «Принять» на реальном PostgreSQL (2 теста; БД должна содержать «test» в имени)
# при первом запуске создайте БД тестов: docker compose exec -T pgsql psql -U crm -d postgres -c "CREATE DATABASE crm_test OWNER crm;"
docker compose exec -e PGSQL_TEST_HOST=pgsql -e PGSQL_TEST_DATABASE=crm_test -e PGSQL_TEST_USERNAME=crm -e PGSQL_TEST_PASSWORD=secret app php artisan test --filter=PostgresConcurrencyTest

# Flutter: 26 unit/widget-тестов (модели, API-клиент, хранилище токена, экраны, push, MCP-токены)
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
| GET / POST / DELETE | `/api/mcp-tokens`, `/api/mcp-tokens/{id}` | выпуск (с подтверждением пароля) и отзыв MCP-токенов |

`due_at` принимается в ISO-8601 с часовым поясом и хранится во времени `APP_TIMEZONE`. В каждом файле есть `signed_url` — ссылка на 10 минут без токена, её открывает браузер или `url_launcher`. Вход ограничен: 10 попыток в минуту на пару логин + IP.

## MCP-сервер (Model Context Protocol)

Backend включает официальный **`laravel/mcp`** сервер ([CrmServer.php](backend/app/Mcp/Servers/CrmServer.php)), позволяющий ИИ-агентам (Claude Desktop, Cursor, ChatGPT, n8n и др.) управлять CRM от имени авторизованного пользователя с полным соблюдением `Task::scopeVisibleTo` и `TaskPolicy`.

### Подключение

- **Streamable HTTP:** `POST http://localhost:8088/mcp/crm` (в продакшене `https://api.crm.example.com/mcp/crm`) с заголовком `Authorization: Bearer <sanctum-token>`. Выпустить и скопировать токен (вместе с готовым JSON-конфигом) можно прямо в **Профиле** Flutter-приложения или на странице **«MCP-токены»** в админке (`/admin/mcp-tokens`) с подтверждением текущего пароля — и там же отозвать в один клик. Отключённые сотрудники и гости отклоняются middleware `auth:sanctum` + `active`.
- **Локальный stdio:** `docker compose exec -T -e MCP_USER_EMAIL=admin@crm.local app php artisan mcp:start crm` (без `MCP_USER_EMAIL` в stdio-режиме инструменты возвращают ошибку авторизации).

Пример конфигурации MCP-клиента (Streamable HTTP):

```json
{
  "mcpServers": {
    "crm": {
      "url": "http://localhost:8088/mcp/crm",
      "headers": {
        "Authorization": "Bearer <SANCTUM_TOKEN>"
      }
    }
  }
}
```

### Доступные примитивы

- **Инструменты (13 Tools):**
  - Задачи: `list-tasks`, `get-task`, `create-task`, `update-task`, `delete-task`, `accept-task` (с `lockForUpdate`), `update-task-status`, `add-task-comment`
  - Уведомления: `list-notifications`, `mark-notifications-read`
  - Справочники и администрирование: `list-directory`, `manage-team` (админ), `manage-user` (админ; деактивация сразу отзывает токены)
- **Ресурс (Resource):** `crm://summary` — JSON-сводка по видимым задачам, статусам, просрочкам, непрочитанным уведомлениям и ближайшим 5 дедлайнам.
- **Промпт (Prompt):** `daily-briefing` (`focus`: `all | overdue | team`) — сценарий ежедневного брифинга по задачам и дедлайнам.

## CI/CD (GitLab → Portainer)

Пайплайн `.gitlab-ci.yml`:

1. **test**: `backend:test` (сборка стадии `test` из Dockerfile, Pint, PHPUnit на SQLite и конкурентный тест `lockForUpdate` на PostgreSQL 17), `mobile:test` (format, analyze, test).
2. **build** (ветка по умолчанию и теги): образы `backend` и `web` в GitLab Container Registry с тегами `<sha>` и `latest` (или имя тега). `android:apk` собирается на тегах, а на main запускается вручную.
3. **deploy**: вызов webhook стека Portainer (GitOps), Portainer заново скачивает образы `latest` и пересоздаёт контейнеры.

Раннеру нужен Docker executor в privileged-режиме (docker:dind). Переменные CI/CD:

| Переменная | Пример |
| --- | --- |
| `WEB_API_BASE_URL` | `https://api.crm.example.com/api` |
| `FIREBASE_WEB_VAPID_KEY` | Переопределение Web Push VAPID-ключа из Firebase (опционально; дефолт для `crm-cbbab` уже прописан в `mobile/lib/config.dart`) |
| `PORTAINER_WEBHOOK_URL` | URL webhook стека (masked, protected) |
| `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD` | Production-keystore Android (base64 + пароли, опционально `REQUIRE_RELEASE_SIGNING=true`) |

Для push-уведомлений в Portainer (Environment variables стека из `deploy/stack.env.example`) задаются `FIREBASE_PROJECT_ID` и `FIREBASE_CREDENTIALS_JSON` (JSON сервисного аккаунта Firebase, например в base64 одной строкой: `base64 < firebase-adminsdk.json | tr -d '\n'`), а локально — `FIREBASE_CREDENTIALS=storage/app/private/firebase-credentials.json`. Проверить подключение можно командой `php artisan fcm:check`. Для локальной релизной подписи APK скопируйте `mobile/android/key.properties.example` в `mobile/android/key.properties` и укажите путь к `.jks`.

### Развёртывание в Portainer

1. Registries: добавить GitLab Container Registry (deploy token с `read_registry`).
2. Stacks → Add stack → **Repository**: URL этого репозитория, compose path `deploy/portainer-stack.yml`.
3. В **GitOps updates** выбрать механизм **Webhook** и включить **Re-pull image**. Полученный URL записать в `PORTAINER_WEBHOOK_URL` в GitLab. В документации Portainer это описано для Git-стеков без пометки о редакции, а webhook стека из web-редактора помечен как Business Edition. Проверьте, что пункт есть в вашей версии.
4. Заполнить Environment variables из `deploy/stack.env.example`: `APP_KEY` (получить через `docker run --rm --entrypoint "" <registry>/backend php artisan key:generate --show`), пароли БД и MinIO, SMTP, домены.
5. Поставить перед стеком reverse-proxy с TLS (`crm.example.com` → `web:8080`, `api.crm.example.com` → `app:8080`). Готовый конфиг лежит в `deploy/Caddyfile` (`WEB_DOMAIN=crm.example.com API_DOMAIN=api.crm.example.com caddy run --config deploy/Caddyfile`). В `TRUSTED_PROXIES` указать адрес или подсеть прокси и не открывать `APP_PORT` наружу в обход прокси.

Миграции применяются автоматически при старте контейнера `app`. Первого администратора можно создать так: `docker exec -it <app> php artisan tinker`, затем `User::create([...'role' => 'admin'])`, или сидером на тестовом стенде.

## Интерфейс и безопасность

Приложение и админка оформлены в одной системе: светлый фон, бирюзовый акцент `#0d7480`, шрифт Onest (кириллица) и JetBrains Mono для номеров. Шрифты лежат в репозитории под лицензией OFL (`mobile/assets/fonts`, `backend/public/fonts/onest`), CDN шрифтов не нужен. Список задач сгруппирован по срокам: «Просрочено», «Сегодня», «Завтра», «Позже», «Закрытые». На планшете и в браузере навигация уходит в боковую панель, контент держит читаемую ширину.

Веб-сборка Flutter отдаётся с `Cache-Control: no-cache`: у её файлов нет хэша в имени, и с долгим кэшем браузеры оставались бы на старой версии после деплоя. Токен авторизации во Flutter хранится через `flutter_secure_storage` (Keychain / Android Keystore, `android:allowBackup="false"`). При откате транзакции создания или загрузки файлов объекты удаляются из S3 автоматически, а брошенные временные загрузки админки в `tasks/uploads/` очищаются lifecycle-правилом MinIO через 1 день.

## Заметки для выкатки в продакшен

- **iOS APNs для нативных пушей FCM.** Клиент, Web Push (публичный VAPID-ключ для `crm-cbbab` в `mobile/lib/config.dart`) и бэкенд FCM настроены (`google-services.json`, `GoogleService-Info.plist`, `firebase_options.dart`, `firebase-messaging-sw.js`, `FcmChannel`). Для нативных пушей на реальных iPhone нужен платный Apple Developer Program: загрузить APNs Auth Key (`.p8`) в Firebase → Cloud Messaging и включить capability Push Notifications в Xcode (бесплатная альтернатива на iOS 16.4+ — Web Push через PWA «На экран „Домой“» по HTTPS).
- **Боевой keystore Android.** Keystore и CI-переменные настроены (`REQUIRE_RELEASE_SIGNING=true`, `ANDROID_KEYSTORE_*` в GitLab CI, `mobile/android/key.properties` локально без попадания в git). Для сборки боевого APK осталось задать `WEB_API_BASE_URL` в GitLab CI, когда появится домен API.
- **Домен, сервер (HTTPS) и SMTP до продакшена.** Конфиги `deploy/portainer-stack.yml`, `deploy/Caddyfile` (TLS нужен в браузере для WebCrypto в `flutter_secure_storage` и для Web Push) и `deploy/stack.env.example` готовы; как только появятся домен, VPS с Portainer и реальный SMTP, нужно заполнить `APP_URL`, `FRONTEND_URL`, `MAIL_*` в Portainer и задать `WEB_API_BASE_URL` / `PORTAINER_WEBHOOK_URL` в GitLab CI.
- **Образ MinIO.** Образы `pgsty/minio` и `pgsty/mc` перелиты в GitLab Container Registry проекта (`${REGISTRY_IMAGE}/minio` и `${REGISTRY_IMAGE}/mc`), и `deploy/portainer-stack.yml` по умолчанию использует именно это зеркало; локальный `docker-compose.yml` для работы без авторизации в registry оставлен на `pgsty/minio` (оба переопределяются через `MINIO_IMAGE` / `MC_IMAGE`).
