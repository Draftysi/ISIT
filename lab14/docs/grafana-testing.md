# Проверки живой Grafana

| panel | expected | actual rows | result |
| --- | --- | --- | --- |
| События по типам | data rows > 0 | 14 | PASS |
| События по дням | data rows > 0 | 30 | PASS |
| События по категориям | data rows > 0 | 4 | PASS |
| Активные участники | data rows > 0 | 5 | PASS |
| Доля ошибок сервера по дням | data rows > 0 | 30 | PASS |
| Поиск без результата | data rows > 0 | 2 | PASS |
| Последние события | data rows > 0 | 20 | PASS |
| Alert rule | threshold >20 | configured | PASS |
