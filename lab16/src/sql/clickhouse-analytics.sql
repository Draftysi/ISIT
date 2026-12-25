-- 0. Всего событий
SELECT count() AS total FROM events;
-- 1. События по типам
SELECT type, count() AS total FROM events GROUP BY type ORDER BY total DESC,type;
-- 2. События по дням (14 календарных дней, включая сегодня, UTC)
SELECT toDate(occurred_at) AS day,count() AS total FROM events WHERE toDate(occurred_at) BETWEEN today()-13 AND today() GROUP BY day ORDER BY day;
-- 3. Пять самых активных участников
SELECT user_name AS name,user_role AS role,count() AS actions FROM events WHERE user_id>0 AND user_name!='' GROUP BY user_id,name,role ORDER BY actions DESC,user_id LIMIT 5;
-- 4. Категории за семь календарных дней (UTC)
SELECT category,count() AS total,round(100.0*count()/sum(count()) OVER (),2) AS percent FROM events WHERE toDate(occurred_at) BETWEEN today()-6 AND today() GROUP BY category ORDER BY total DESC,category;
-- 5. Часы пик (UTC)
SELECT toHour(occurred_at) AS hour,count() AS total FROM events GROUP BY hour ORDER BY hour;
-- 6. Поисковые запросы без результата (ключи ЛР13: query, found, took_ms)
SELECT JSONExtractString(details,'query') AS query,count() AS total FROM events WHERE type='search' AND JSONHas(details,'found') AND JSONExtractUInt(details,'found')=0 AND query NOT IN ('','[redacted]') GROUP BY query ORDER BY total DESC,query LIMIT 10;
