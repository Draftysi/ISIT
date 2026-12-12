# Сравнение индекса idx_events_type_time

Дата UTC: 2026-12-12T22:57:57+00:00. Одинаковый запрос, 5 измерений после прогрева каждого режима. Остальные индексы сохраняются; план выбирает PostgreSQL. Удаление индекса только внутри транзакции с ROLLBACK.

```sql
SELECT id,occurred_at,type FROM events WHERE type='server_error' AND occurred_at >= (now() AT TIME ZONE 'UTC')::date - interval '5 days' AND occurred_at < (now() AT TIME ZONE 'UTC')::date - interval '4 days' ORDER BY occurred_at DESC,id DESC;
```

| Режим | Измерения, мс | Среднее, мс | Строк |
|---|---|---:|---:|
| С индексом | 0.16, 0.147, 0.143, 0.14, 0.14 | 0.146 | 404 |
| Без индекса | 0.438, 0.403, 0.425, 0.375, 0.859 | 0.5 | 404 |

## С индексом

```json
{
    "Plan": {
        "Node Type": "Sort",
        "Parallel Aware": false,
        "Async Capable": false,
        "Startup Cost": 246.02,
        "Total Cost": 246.24,
        "Plan Rows": 88,
        "Plan Width": 29,
        "Actual Startup Time": 0.114,
        "Actual Total Time": 0.124,
        "Actual Rows": 404,
        "Actual Loops": 1,
        "Sort Key": [
            "occurred_at DESC",
            "id DESC"
        ],
        "Sort Method": "quicksort",
        "Sort Space Used": 47,
        "Sort Space Type": "Memory",
        "Shared Hit Blocks": 67,
        "Shared Read Blocks": 0,
        "Shared Dirtied Blocks": 0,
        "Shared Written Blocks": 0,
        "Local Hit Blocks": 0,
        "Local Read Blocks": 0,
        "Local Dirtied Blocks": 0,
        "Local Written Blocks": 0,
        "Temp Read Blocks": 0,
        "Temp Written Blocks": 0,
        "Plans": [
            {
                "Node Type": "Bitmap Heap Scan",
                "Parent Relationship": "Outer",
                "Parallel Aware": false,
                "Async Capable": false,
                "Relation Name": "events",
                "Alias": "events",
                "Startup Cost": 5.43,
                "Total Cost": 243.18,
                "Plan Rows": 88,
                "Plan Width": 29,
                "Actual Startup Time": 0.035,
                "Actual Total Time": 0.07,
                "Actual Rows": 404,
                "Actual Loops": 1,
                "Recheck Cond": "(((type)::text = 'server_error'::text) AND (occurred_at >= (((now() AT TIME ZONE 'UTC'::text))::date - '5 days'::interval)) AND (occurred_at < (((now() AT TIME ZONE 'UTC'::text))::date - '4 days'::interval)))",
                "Rows Removed by Index Recheck": 0,
                "Exact Heap Blocks": 62,
                "Lossy Heap Blocks": 0,
                "Shared Hit Blocks": 67,
                "Shared Read Blocks": 0,
                "Shared Dirtied Blocks": 0,
                "Shared Written Blocks": 0,
                "Local Hit Blocks": 0,
                "Local Read Blocks": 0,
                "Local Dirtied Blocks": 0,
                "Local Written Blocks": 0,
                "Temp Read Blocks": 0,
                "Temp Written Blocks": 0,
                "Plans": [
                    {
                        "Node Type": "Bitmap Index Scan",
                        "Parent Relationship": "Outer",
                        "Parallel Aware": false,
                        "Async Capable": false,
                        "Index Name": "idx_events_type_time",
                        "Startup Cost": 0,
                        "Total Cost": 5.41,
                        "Plan Rows": 88,
                        "Plan Width": 0,
                        "Actual Startup Time": 0.03,
                        "Actual Total Time": 0.03,
                        "Actual Rows": 404,
                        "Actual Loops": 1,
                        "Index Cond": "(((type)::text = 'server_error'::text) AND (occurred_at >= (((now() AT TIME ZONE 'UTC'::text))::date - '5 days'::interval)) AND (occurred_at < (((now() AT TIME ZONE 'UTC'::text))::date - '4 days'::interval)))",
                        "Shared Hit Blocks": 5,
                        "Shared Read Blocks": 0,
                        "Shared Dirtied Blocks": 0,
                        "Shared Written Blocks": 0,
                        "Local Hit Blocks": 0,
                        "Local Read Blocks": 0,
                        "Local Dirtied Blocks": 0,
                        "Local Written Blocks": 0,
                        "Temp Read Blocks": 0,
                        "Temp Written Blocks": 0
                    }
                ]
            }
        ]
    },
    "Planning": {
        "Shared Hit Blocks": 0,
        "Shared Read Blocks": 0,
        "Shared Dirtied Blocks": 0,
        "Shared Written Blocks": 0,
        "Local Hit Blocks": 0,
        "Local Read Blocks": 0,
        "Local Dirtied Blocks": 0,
        "Local Written Blocks": 0,
        "Temp Read Blocks": 0,
        "Temp Written Blocks": 0
    },
    "Planning Time": 0.048,
    "Triggers": [],
    "Execution Time": 0.14
}
```

## Без индекса

```json
{
    "Plan": {
        "Node Type": "Sort",
        "Parallel Aware": false,
        "Async Capable": false,
        "Startup Cost": 651.03,
        "Total Cost": 651.25,
        "Plan Rows": 88,
        "Plan Width": 29,
        "Actual Startup Time": 0.83,
        "Actual Total Time": 0.841,
        "Actual Rows": 404,
        "Actual Loops": 1,
        "Sort Key": [
            "occurred_at DESC",
            "id DESC"
        ],
        "Sort Method": "quicksort",
        "Sort Space Used": 47,
        "Sort Space Type": "Memory",
        "Shared Hit Blocks": 456,
        "Shared Read Blocks": 0,
        "Shared Dirtied Blocks": 0,
        "Shared Written Blocks": 0,
        "Local Hit Blocks": 0,
        "Local Read Blocks": 0,
        "Local Dirtied Blocks": 0,
        "Local Written Blocks": 0,
        "Temp Read Blocks": 0,
        "Temp Written Blocks": 0,
        "Plans": [
            {
                "Node Type": "Bitmap Heap Scan",
                "Parent Relationship": "Outer",
                "Parallel Aware": false,
                "Async Capable": false,
                "Relation Name": "events",
                "Alias": "events",
                "Startup Cost": 36.3,
                "Total Cost": 648.19,
                "Plan Rows": 88,
                "Plan Width": 29,
                "Actual Startup Time": 0.103,
                "Actual Total Time": 0.339,
                "Actual Rows": 404,
                "Actual Loops": 1,
                "Recheck Cond": "((occurred_at >= (((now() AT TIME ZONE 'UTC'::text))::date - '5 days'::interval)) AND (occurred_at < (((now() AT TIME ZONE 'UTC'::text))::date - '4 days'::interval)))",
                "Rows Removed by Index Recheck": 0,
                "Filter": "((type)::text = 'server_error'::text)",
                "Rows Removed by Filter": 836,
                "Exact Heap Blocks": 448,
                "Lossy Heap Blocks": 0,
                "Shared Hit Blocks": 456,
                "Shared Read Blocks": 0,
                "Shared Dirtied Blocks": 0,
                "Shared Written Blocks": 0,
                "Local Hit Blocks": 0,
                "Local Read Blocks": 0,
                "Local Dirtied Blocks": 0,
                "Local Written Blocks": 0,
                "Temp Read Blocks": 0,
                "Temp Written Blocks": 0,
                "Plans": [
                    {
                        "Node Type": "Bitmap Index Scan",
                        "Parent Relationship": "Outer",
                        "Parallel Aware": false,
                        "Async Capable": false,
                        "Index Name": "idx_events_time",
                        "Startup Cost": 0,
                        "Total Cost": 36.28,
                        "Plan Rows": 1197,
                        "Plan Width": 0,
                        "Actual Startup Time": 0.077,
                        "Actual Total Time": 0.077,
                        "Actual Rows": 1240,
                        "Actual Loops": 1,
                        "Index Cond": "((occurred_at >= (((now() AT TIME ZONE 'UTC'::text))::date - '5 days'::interval)) AND (occurred_at < (((now() AT TIME ZONE 'UTC'::text))::date - '4 days'::interval)))",
                        "Shared Hit Blocks": 8,
                        "Shared Read Blocks": 0,
                        "Shared Dirtied Blocks": 0,
                        "Shared Written Blocks": 0,
                        "Local Hit Blocks": 0,
                        "Local Read Blocks": 0,
                        "Local Dirtied Blocks": 0,
                        "Local Written Blocks": 0,
                        "Temp Read Blocks": 0,
                        "Temp Written Blocks": 0
                    }
                ]
            }
        ]
    },
    "Planning": {
        "Shared Hit Blocks": 0,
        "Shared Read Blocks": 0,
        "Shared Dirtied Blocks": 0,
        "Shared Written Blocks": 0,
        "Local Hit Blocks": 0,
        "Local Read Blocks": 0,
        "Local Dirtied Blocks": 0,
        "Local Written Blocks": 0,
        "Temp Read Blocks": 0,
        "Temp Written Blocks": 0
    },
    "Planning Time": 0.046,
    "Triggers": [],
    "Execution Time": 0.859
}
```

Результаты запроса совпадают: да. Индекс восстановлен: да. Отношение среднего времени без индекса к времени с индексом: 3.42. Время зависит от селективности, кэша страниц и выбора плана; на малом наборе индекс может не дать выигрыша.
