SELECT count(*) AS total FROM events;
SELECT type,count(*) AS total FROM events GROUP BY type ORDER BY total DESC,type;
SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events WHERE (occurred_at AT TIME ZONE 'UTC')::date BETWEEN (now() AT TIME ZONE 'UTC')::date-13 AND (now() AT TIME ZONE 'UTC')::date GROUP BY day ORDER BY day;
SELECT u.full_name AS name,u.role AS role,count(*) AS actions FROM events e JOIN users u ON e.user_id=u.id GROUP BY e.user_id,name,role ORDER BY actions DESC,e.user_id LIMIT 5;
SELECT category,count(*) AS total,round(100.0*count(*)/sum(count(*)) OVER (),2) AS percent FROM events WHERE (occurred_at AT TIME ZONE 'UTC')::date BETWEEN (now() AT TIME ZONE 'UTC')::date-6 AND (now() AT TIME ZONE 'UTC')::date GROUP BY category ORDER BY total DESC,category;
SELECT extract(hour FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,count(*) AS total FROM events GROUP BY hour ORDER BY hour;
SELECT details->>'query' AS query,count(*) AS total FROM events WHERE type='search' AND jsonb_exists(details, 'found') AND (details->>'found')::int=0 AND details->>'query' NOT IN ('','[redacted]') GROUP BY query ORDER BY total DESC,query LIMIT 10;
