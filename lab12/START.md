# Запуск ЛР12

Требуется Docker Desktop в режиме Linux containers, Git и PowerShell. Из корня репозитория:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab12\verify.ps1
```

Скрипт автоматически использует локальный базовый образ ЛР11, если он имеется (`isit-lab11-php-base:local` или `isit-lab11-own-app:latest`), иначе `php:8.4-cli`. Для проверки обычной сборки с загрузкой зависимостей добавьте `-FreshBase`. При сетевой ошибке PECL можно указать `$env:LAB12_PHP_BASE = 'isit-lab11-php-base:local'` (образ должен уже существовать) и повторить запуск. Проверка с локальным образом не равна проверке скачивания зависимостей с нуля.

Скрипт сбрасывает только данные `room_booking_lab12`. По умолчанию проект `isit-lab12-own`, порты 8015/5439/6385. Он запускает 26 проверок REST API, 25 проверок кэша, 29 проверок очереди, пять автономных модульных проверок, новые тесты событий, проверку 503 при остановленном Redis, генерацию учебных данных, SQL-аналитику и сравнение индекса. Количество пройденных проверок определяется из вывода, не заранее. `-SkipRegression` повторяет только проверки ЛР12.

## Ручная демонстрация

Из `lab12/src` (при уже запущенном проекте):

```powershell
docker compose -p isit-lab12-own exec -T app php bin/events-check.php
docker compose -p isit-lab12-own exec -T app php bin/events-tail.php --limit=10
docker compose -p isit-lab12-own exec -T app php bin/analytics.php
```

Клиент: http://127.0.0.1:8015/client/. Учебные аккаунты anna@example.com (admin), ivan@example.com (user), пароль 123456. Пример API: `GET /api/events?type=login&user_id=2&limit=5&sort=-time`; токен в Authorization Bearer. Учебная ошибка: GET /api/debug/error под администратором.

Отдельный Worker из ЛР11 включается `docker compose -p isit-lab12-own --profile background up -d worker`. Перед автотестами или reset его необходимо остановить. Для просмотра и аналитики worker не требуется. Запуск из чистого клона возможен в другом каталоге с отдельными портами:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab12\verify.ps1 -ProjectName isit-lab12-clean-check -AppPort 8016 -DbPort 5440 -RedisPort 6386
```

## Оформление скриншотов

[docs/screenshots.md](docs/screenshots.md). После сохранения PNG в `lab12/images` запустить `powershell -NoProfile -ExecutionPolicy Bypass -File .\lab12\embed-screenshots.ps1` — изображения будут вставлены непосредственно в README.
