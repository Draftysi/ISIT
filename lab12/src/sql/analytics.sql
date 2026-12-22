-- @query 0 Доля ошибок по дням
SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day, count(*) AS total,
 count(*) FILTER (WHERE type='server_error') AS errors,
 round(100.0*count(*) FILTER (WHERE type='server_error')/count(*),2) AS percent
FROM events GROUP BY day ORDER BY day;
-- @query 1 Количество событий по типам
SELECT type,count(*) AS total FROM events GROUP BY type ORDER BY total DESC,type;
-- @query 2 Пять активных участников
SELECT u.full_name AS name,u.role,count(*) AS actions FROM events e JOIN users u ON u.id=e.user_id
GROUP BY u.id,u.full_name,u.role ORDER BY actions DESC,u.id LIMIT 5;
-- @query 3 События по дням за последние 14 календарных дней
WITH days AS (SELECT generate_series(((now() AT TIME ZONE 'UTC')::date-13)::timestamp,((now() AT TIME ZONE 'UTC')::date)::timestamp,interval '1 day')::date AS day),
 counts AS (SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events GROUP BY 1)
SELECT days.day,coalesce(counts.total,0) AS total FROM days LEFT JOIN counts USING(day) ORDER BY day;
-- @query 4 Распределение по категориям
SELECT category,count(*) AS total,round(100.0*count(*)/sum(count(*)) OVER (),2) AS percent FROM events GROUP BY category ORDER BY total DESC,category;
-- @query 5 В какие часы активность выше всего
SELECT extract(hour FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,count(*) AS total FROM events GROUP BY hour ORDER BY total DESC,hour;
-- @query 6 Подозрительные неудачные входы за скользящий час
WITH failed AS (SELECT ip,occurred_at,count(*) OVER(PARTITION BY ip ORDER BY occurred_at RANGE BETWEEN interval '1 hour' PRECEDING AND CURRENT ROW) AS attempts FROM events WHERE type='login_failed' AND ip IS NOT NULL)
SELECT host(ip) AS ip, max(attempts) AS max_attempts FROM failed WHERE attempts>=5 GROUP BY ip ORDER BY max_attempts DESC,ip;
-- @query 7 Средняя активность в будни и выходные
WITH days AS (SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events GROUP BY 1)
SELECT CASE WHEN extract(isodow FROM day)<=5 THEN 'weekday' ELSE 'weekend' END AS period,count(*) AS days,round(avg(total),2) AS mean_events FROM days GROUP BY period ORDER BY period;
-- @query 8 Неудачные входы по дням
SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS failed FROM events WHERE type='login_failed' GROUP BY day ORDER BY failed DESC,day;
