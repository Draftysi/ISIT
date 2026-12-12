# Визуальные подтверждения

Все изображения получены при фактическом запуске собственного приложения ЛР11. В README они встроены непосредственно.

| Изображение | Что подтверждает | Дополнительные материалы |
|---|---|---|
| [queue-check.png](../images/queue-check.png) | LPUSH, BLMOVE, ACK; выполнение трёх задач | [queue-check.txt](queue-check.txt) |
| [worker-experiments.png](../images/worker-experiments.png) | Три попытки, dead, flaky, авария, восстановление, корректная остановка | [worker-retries.txt](worker-retries.txt), [worker-killed.txt](worker-killed.txt), [worker-recovered.txt](worker-recovered.txt), [worker-graceful.txt](worker-graceful.txt) |
| [dispatch.png](../images/dispatch.png) | HTTP 200 и X-Job-Id, ожидающая задача, START/DONE, пустая очередь | [testing.md](testing.md) |
| [results.png](../images/results.png) | 80 из 80 тестов, средние замеры | [api-tests.txt](api-tests.txt), [cache-tests.txt](cache-tests.txt), [queue-tests.txt](queue-tests.txt), [benchmark.md](benchmark.md) |
| [benchmark.svg](../images/benchmark.svg) | Диаграмма времени ответа и готовности | [benchmark.json](benchmark.json) |

Дополнительный эксперимент Docker-воркера подтверждён [журналом перезапуска](docker-worker.txt). Он не входит в исходные 80 автоматизированных проверок.
