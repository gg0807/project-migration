# Phase 6 — Scaling AI Services for 500 Concurrent Clinics (Design Note)

**Status: design only.** MedCare CRM has no AI feature today. This note sets the rules any future AI feature (a clinical-summary or ticket-triage assistant) must follow so that it cannot exhaust PHP-FPM workers or leak data between clinics. Infrastructure named here (Redis, RabbitMQ) is a proposal and has not been provisioned.

## 1. The problem in numbers

| Assumption | Value |
|---|---|
| Clinics | 500 |
| Peak concurrent staff sessions | ~2,000 (4 per clinic) |
| LLM call latency | 2–30 s (long outputs, provider load) |
| PHP-FPM `pm.max_children` per app node | ~50 |

If PHP-FPM workers call the LLM **synchronously**, each worker is blocked for the whole LLM call. 50 workers ÷ a 15 s average call is about **3.3 AI requests per second per node**. A few dozen clinics clicking "summarise" at once occupies every worker, and normal pages such as `/patients` and `/billing` start queueing and returning 502/504. **Rule: no PHP-FPM worker may wait on an LLM for more than a few seconds.**

## 2. Four controls

### 2.1 Asynchronous queuing (batch and heavy work)
- The PHP request validates, writes a job row (`ai_jobs`: `id`, `tenant_id`, `user_id`, `kind`, `input_hash`, `status`), publishes `{job_id}` to RabbitMQ or Redis Streams, and returns **202 + job id** in under 100 ms.
- Separate worker processes (CLI PHP or another runtime, **not** FPM) consume the queue, call the LLM and store the result.
- The UI polls `GET /ai/jobs/{id}` or listens over Server-Sent Events (SSE, §2.2).
- **Per-tenant fairness:** a queue partition or concurrency cap per `tenant_id` (for example at most 3 in-flight jobs per clinic), so one clinic's month-end batch cannot starve the others.
- Job payloads carry **IDs, not PII**. The worker loads data under the job's `tenant_id`, applies the same redaction as `redact_log_context()`, and only then builds the prompt.

### 2.2 Streaming (interactive answers)
- Server-Sent Events from a **dedicated streaming endpoint** (a small async service, or a separate FPM pool with its own `max_children`), never from the main app pool.
- Time-to-first-token is typically under 1–2 s, which avoids proxy and load-balancer 504s on long answers.
- The stream is authenticated with a short-lived token bound to the `user_id` and `tenant_id` from the session; the browser never sends a tenant ID.

### 2.3 Timeouts, retries and circuit breaker
| Setting | Value |
|---|---|
| Connect timeout | 5 s |
| Read / overall timeout (sync path) | 20 s; the async path allows 60 s |
| Retries | Only on `429`, `503` and network errors: exponential backoff with jitter (1 s, 2 s, 4 s), max 3, honouring `Retry-After` |
| Circuit breaker | Opens after 50% failures over a 30 s window (minimum 20 calls), half-opens after 60 s |
| Degraded mode | When the breaker is open, the UI shows "AI summary temporarily unavailable" and every non-AI workflow keeps working. AI is never on the critical path of booking, billing or reporting. |

### 2.4 Tenant-scoped caching
- Cache key: `ai:v{prompt_version}:{tenant_id}:{role}:{sha256(normalised_input)}`.
- **Never** a key without `tenant_id`: two clinics asking the same question must not share an entry, because the answer can embed patient data.
- `role` is in the key because doctors and receptionists may see different detail.
- Only cache **deterministic** calls (temperature 0, fixed prompt version). TTL ≤ 24 h. Purge a tenant's keys on any patient record change or erasure request.
- Cached values are encrypted at rest when they contain clinical text.

## 3. Data protection rules for AI calls
1. Patient identifiers sent to the LLM are pseudonymised: MRN instead of name, and no national ID, DOB, phone, email, address or card data. Reuse the redaction list in `app/Lib/LegacyHelpers.php:183-230`.
2. No `.env` secrets, logs or DB dumps in prompts.
3. Every AI call is written to `audit_logs` (`action = 'AI_REQUEST'`, `tenant_id`, `user_id`, `kind`, `input_hash`), with no prompt text.
4. The provider contract must exclude training on customer data and define retention, as required by PDPA and healthcare policy. This needs Compliance sign-off before go-live.

## 4. Monitoring

| Signal | Alert |
|---|---|
| Queue depth / oldest job age | > 500 jobs or > 2 min |
| LLM p95 latency, error rate | p95 > 20 s; errors > 5% over 5 min |
| Breaker state changes | Any open state |
| FPM `active processes / max_children` on the main pool | > 80% for 2 min (shows AI work is leaking into the main pool) |
| Cache hit ratio per tenant | Informational; a sudden drop after a deploy suggests the prompt version changed |
| Cost per tenant per day | Budget threshold per clinic |

## 5. Prerequisites in this codebase
- The extracted services planned in `ROADMAPS.md` (patient search, billing, reports) are what an AI worker would call. AI work therefore comes **after** the Strangler-Fig extraction waves.
- `audit_logs` must be InnoDB (it is in the `medcare_php8_XX` schema) so that AI audit rows commit atomically with the job.
