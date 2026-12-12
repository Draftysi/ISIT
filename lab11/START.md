# Запуск и проверка ЛР11

Из корня ISIT в PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab11\verify.ps1
```

Docker Desktop должен быть запущен. Скрипт создаёт только окружение `isit-lab11-own`, сбрасывает учебные данные ЛР11 и оставляет веб-сервер запущенным. При ошибке останавливается; смотреть последнюю команду и журнал в `docs`. Не запускать одновременно с ручным воркером ЛР11. Предыдущие лабораторные не сбрасываются.

Для ручных команд из корня:

```powershell
$env:DB_PORT='5437'; $env:REDIS_PORT='6383'
docker compose -p isit-lab11-own -f lab11/src/docker-compose.yml exec app php bin/worker.php
```

Открыть <http://127.0.0.1:8013/client/>. Учебные аккаунты описаны в README. Для новой проверки сначала остановить ручной воркер.

Фактические результаты: `docs/testing.md`, `docs/benchmark.md`, `images/benchmark.svg`, `docs/screenshots.md` и `docs/clean-clone.txt`.


## Отдельный Docker-воркер

Из корня ISIT после запуска приложения:

```powershell
docker compose -p isit-lab11-own -f lab11/src/docker-compose.yml --profile background up -d --build --wait worker
docker compose -p isit-lab11-own -f lab11/src/docker-compose.yml --profile background logs -f worker
```

Перед `verify.ps1`, сбросом базы или запуском ручного воркера остановить контейнер:

```powershell
docker compose -p isit-lab11-own -f lab11/src/docker-compose.yml --profile background stop worker
```

Автоматическая проверка перезапуска (очередь должна быть пуста):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab11\verify-worker.ps1
```

Проверка не сбрасывает БД, ставит одну учебную задачу, аварийно завершает дочерний PHP-процесс и проверяет счётчик перезапусков, восстановление, отсутствие дублей и пустую очередь. После проверки Docker-воркер останавливается; приложение остаётся запущенным.

## Сетевые ошибки при сборке PHP

Обычная сборка использует `php:8.4-cli` и PECL. Если PECL недоступен, но имеется ранее собранный совместимый образ PHP 8.4 с phpredis, PDO PostgreSQL, curl и mbstring, можно использовать его как базовый (вместо `IMAGE_ID` подставить идентификатор такого образа из `docker images`).

```powershell
docker tag IMAGE_ID isit-lab11-php-base:local
$env:LAB11_PHP_BASE='isit-lab11-php-base:local'
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab11\verify.ps1
```

Dockerfile добавляет pcntl при необходимости. Этот обход не заменяет проверку обычной сборки на компьютере без локального образа. Для возвращения к обычной сборке: `Remove-Item Env:LAB11_PHP_BASE -ErrorAction SilentlyContinue`.
