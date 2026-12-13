# Запуск ЛР13

Требуется Docker Desktop с Compose, Git и свободная память для OpenSearch (желательно выделить Docker не менее 4 ГБ, JVM по умолчанию 512 МБ). При ошибке 137 остановить ненужные контейнеры, увеличить память либо установить `$env:OPENSEARCH_JAVA_OPTS='-Xms256m -Xmx256m'` перед запуском. Если OpenSearch сообщает о `vm.max_map_count`, настроить его не ниже 262144 в Linux/WSL2 Docker Desktop согласно сообщению сервера. На учебном стенде OpenSearch security plugin выключен, порт открыт только на 127.0.0.1.

Из корня Git-репозитория:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab13\verify.ps1
```

Скрипт использует локальный `isit-lab11-php-base:local`, если образ есть; иначе официальный `php:8.4-cli`. При необходимости выбрать `$env:LAB13_PHP_BASE='isit-lab11-php-base:local'`. Опция `-FreshBase` использует официальный PHP-образ и требует доступа к Docker Hub, пакетам Debian и PECL. OpenSearch 2.17.1 необходимо загрузить из Docker Hub, если его нет локально. Не удаляйте чужие образы или базы.

После успешной проверки: http://127.0.0.1:8017/client/ ; учебный вход `anna@example.com` / `123456`, либо `ivan@example.com` / `123456`. Поиск «встречи» или «продаж». Старые лабораторные не сбрасываются. В конце скрипт восстанавливает пять исходных бронирований, новый индекс и пустые очереди; первоначальные результаты и журналы сохранены в docs.

Для демонстрации ручной синхронизации (из корня):

```powershell
docker compose -p isit-lab13-own -f lab13/src/docker-compose.yml exec -T app php bin/search-check.php
docker compose -p isit-lab13-own -f lab13/src/docker-compose.yml exec -T app php bin/search-demo.php "встречи"
docker compose -p isit-lab13-own -f lab13/src/docker-compose.yml exec -T app php bin/queue-stats.php --queue=search
docker compose -p isit-lab13-own -f lab13/src/docker-compose.yml exec -T app php bin/worker.php --queue=search --until-empty
```

Для постоянных воркеров запустить оба сервиса профиля `background` с тем же PHP-образом и портами (`docker compose -p isit-lab13-own -f lab13/src/docker-compose.yml --profile background up -d worker search-worker`). Перед тестами и полной переиндексацией остановить их. `bin/reindex.php` восстанавливает копию из PostgreSQL. `bin/worker.php` без `--queue=search` обрабатывает уведомления и CSV.

Чистый клон проверяется с другим `-ProjectName isit-lab13-clean-check -AppPort 8018 -DbPort 5442 -RedisPort 6388 -SearchPort 9204`; запускайте после коммита, из копии репозитория. Сохраните первоначальные отчёты и скриншоты в основном репозитории. При недостатке памяти сначала остановите контейнеры основного проекта ЛР13 (без `-v`).

## Сеть OpenSearch и проверка отказа

Для исключения задержки DNS при остановке контейнера OpenSearch получает фиксированный адрес `10.213.13.10` внутри сети проекта. В чистом клоне скрипт автоматически использует `10.213.14.10`. При конфликте подсетей можно задать другую свободную частную сеть через `LAB13_NET_PREFIX` (первые три октета IPv4, например `10.213.15`); при ручных командах для клона необходимо задавать тот же префикс и порты. При изменении сети существующего проекта сначала выполнить `docker compose --profile background down` с правильными `-p` и `-f`, без `-v`. Именованные тома сохраняются. Проверка физического отказа требует HTTP 200 в режиме PostgreSQL и не более 2500 мс по серверному и внешнему замерам на учебном стенде (сетевой таймаут cURL остаётся 1000 мс).
