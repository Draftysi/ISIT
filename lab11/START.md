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

Перед сдачей проверить `docs/testing.md`, `docs/benchmark.md`, `images/benchmark.svg`, приложить фактические скриншоты по `docs/screenshots.md` и выполнить проверку чистого клона.
