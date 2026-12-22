# Запуск ЛР15 (Windows)

Из корня репозитория `ISIT` на ветке `lab15`:

1. Открыть Docker Desktop и дождаться запуска.
2. Выполнить в CMD:
   ```cmd
   powershell -NoProfile -ExecutionPolicy Bypass -File .\lab15\verify.ps1
   ```
   Скрипт использует только отдельный проект `isit-lab15-own`, базы и кеш ЛР15; предыдущие лабораторные не сбрасываются. Он запускает только PostgreSQL, Redis и PHP, выполняет проверки, затем запускает воркер. При наличии локального PHP-образа предыдущих ЛР переиспользует его.
3. Открыть http://127.0.0.1:8021/client/ — учебный вход `anna@example.com`, пароль `123456`. Режим mock, API-ключ не нужен.

Первый запуск без тестов: `powershell -NoProfile -ExecutionPolicy Bypass -File .\lab15\verify.ps1 -Phase Setup`.

Фоновый воркер (если запускался только Setup): `docker compose -p isit-lab15-own -f lab15/src/docker-compose.yml --profile background up -d worker`.

**Не запускайте сброс БД с реальными данными.** Проверочный скрипт восстанавливает только учебные данные базы ЛР15.

## Остановка для экономии ресурсов

`docker compose -p isit-lab15-own -f lab15/src/docker-compose.yml --profile background stop`

Не используйте `down -v`, если хотите сохранить данные. Режим реального AI включается только по явной настройке переменных окружения, см. docs/ai.md.
