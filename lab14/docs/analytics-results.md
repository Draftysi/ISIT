# Аналитические запросы ClickHouse

UTC: 2026-12-13T08:22:11+00:00

## 0. Всего событий

```sql
SELECT count() AS total FROM events
```

| total |
| --- |
| 22000 |

## 1. События по типам

```sql
SELECT type, count() AS total FROM events GROUP BY type ORDER BY total DESC,type
```

| type | total |
| --- | --- |
| booking_updated | 4309 |
| login | 2243 |
| job_completed | 2234 |
| search | 2000 |
| server_error | 1474 |
| booking_created | 1138 |
| login_failed | 1120 |
| room_deleted | 1106 |
| booking_deleted | 1070 |
| room_created | 1070 |
| room_updated | 1067 |
| report_downloaded | 1063 |
| logout | 1062 |
| report_requested | 1044 |

## 2. Динамика за 14 дней

```sql
SELECT toDate(occurred_at) AS day,count() AS total FROM events WHERE toDate(occurred_at) BETWEEN today()-13 AND today() GROUP BY day ORDER BY day
```

| day | total |
| --- | --- |
| 2026-11-30 | 921 |
| 2026-12-01 | 991 |
| 2026-12-02 | 944 |
| 2026-12-03 | 967 |
| 2026-12-04 | 955 |
| 2026-12-05 | 236 |
| 2026-12-06 | 257 |
| 2026-12-07 | 1015 |
| 2026-12-08 | 1269 |
| 2026-12-09 | 978 |
| 2026-12-10 | 1005 |
| 2026-12-11 | 943 |
| 2026-12-12 | 398 |
| 2026-12-13 | 14 |

## 3. Пять активных участников

```sql
SELECT user_name AS name,user_role AS role,count() AS actions FROM events WHERE user_id>0 AND user_name!='' GROUP BY user_id,name,role ORDER BY actions DESC,user_id LIMIT 5
```

| name | role | actions |
| --- | --- | --- |
| Иван Петров | user | 10451 |
| Анна Иванова | admin | 2981 |
| Мария Соколова | user | 2888 |
| Елена Смирнова | user | 2287 |
| Дмитрий Орлов | user | 2273 |

## 4. Категории за 7 дней

```sql
SELECT category,count() AS total,round(100.0*count()/sum(count()) OVER (),2) AS percent FROM events WHERE toDate(occurred_at) BETWEEN today()-6 AND today() GROUP BY category ORDER BY total DESC,category
```

| category | total | percent |
| --- | --- | --- |
| data | 2896 | 51.51 |
| system | 1175 | 20.9 |
| auth | 1137 | 20.22 |
| search | 414 | 7.36 |

## 5. Часы пик UTC

```sql
SELECT toHour(occurred_at) AS hour,count() AS total FROM events GROUP BY hour ORDER BY hour
```

| hour | total |
| --- | --- |
| 0 | 126 |
| 1 | 132 |
| 2 | 122 |
| 3 | 121 |
| 4 | 118 |
| 5 | 125 |
| 6 | 137 |
| 7 | 112 |
| 8 | 1828 |
| 9 | 1845 |
| 10 | 1819 |
| 11 | 1814 |
| 12 | 1874 |
| 13 | 1822 |
| 14 | 2113 |
| 15 | 1872 |
| 16 | 1796 |
| 17 | 1802 |
| 18 | 1805 |
| 19 | 124 |
| 20 | 109 |
| 21 | 123 |
| 22 | 119 |
| 23 | 142 |

## 6. Поиск без результата

```sql
SELECT JSONExtractString(details,'query') AS query,count() AS total FROM events WHERE type='search' AND JSONHas(details,'found') AND JSONExtractUInt(details,'found')=0 AND query NOT IN ('','[redacted]') GROUP BY query ORDER BY total DESC,query LIMIT 10
```

| query | total |
| --- | --- |
| абракадабра | 333 |
| кварц | 333 |
