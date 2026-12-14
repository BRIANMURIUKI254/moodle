# Admissions Moodle Web Services — exact schemas

Transport: Moodle REST (`/webservice/rest/server.php`), `moodlewsrestformat=json`, service token with capabilities below.

---

## `local_btiportal_list_programmes_for_website`

**Capability:** `local/btiportal:viewacademic`

### Request (POST body or query)

| Parameter | Type | Required | Default |
|-----------|------|----------|---------|
| `wstoken` | string | yes | — |
| `wsfunction` | string | yes | `local_btiportal_list_programmes_for_website` |
| `moodlewsrestformat` | string | yes | `json` |
| `status` | string | no | `active` |

### Response (200, JSON)

Academic envelope:

```json
{
  "success": true,
  "data": {
    "count": 1,
    "items": [
      {
        "id": 3,
        "code": "BSC-CS",
        "name": "BSc Computer Science",
        "status": "active",
        "currency": "KES",
        "feeAmount": "KES 120,000",
        "registrationFee": "KES 2,000",
        "initialCourseFee": "KES 15,000",
        "tuitionFeeMinor": 12000000,
        "registrationFeeMinor": 200000,
        "initialCourseFeeMinor": 1500000,
        "paymentArrangement": "Pay registration first, then initial course fee after admission.",
        "duration": 4,
        "durationunit": "years",
        "durationText": "4 years",
        "cohorts": [
          {
            "intakeId": 7,
            "name": "January 2027",
            "startDate": "2027-01-01",
            "endDate": "2027-06-30",
            "status": "open",
            "registrationFee": "",
            "initialCourseFee": "",
            "registrationFeeMinor": 0,
            "initialCourseFeeMinor": 0,
            "paymentArrangement": "",
            "deliveryMode": "online",
            "moodleCohortId": 42
          }
        ]
      }
    ]
  },
  "errors": []
}
```

### Fees: currency and units

| Field suffix | Meaning |
|--------------|---------|
| `*Fee` (no Minor) | **Display only** — major units with currency prefix (e.g. `KES 2,000`). Empty string when amount is 0. |
| `*FeeMinor` | **Authoritative** — integer **minor units** (same as Paystack: KES × 100). Used internally for checkout. |
| `currency` | Uppercase ISO code from programme (`tuitionfeecurrency`, default `KES`). |

On the **website programme feed**, each cohort’s `*Fee` / `*FeeMinor` values are **effective** amounts (programme defaults applied when no per-intake override is stored). Checkout uses the same resolution. The portal **admin** API `get_admissions_programme_setup` still returns raw override columns on each intake (`0` = inherit programme default).

---

## `local_btiportal_initialize_admissions_fee_payment`

**Capability:** `local/btiportal:managestudentfees`

### Request

| Parameter | Type | Required | Notes |
|-----------|------|----------|-------|
| `wstoken` | string | yes | |
| `wsfunction` | string | yes | `local_btiportal_initialize_admissions_fee_payment` |
| `moodlewsrestformat` | string | yes | `json` |
| `userid` | int | **yes** | Applicant Moodle user id |
| `application_reference` | string | **yes** | CMS application id (e.g. `BTI/APP/2026/0042`) |
| `programmeid` | int | **yes** | **`programmeid`** — `local_btiportal_programme.id` (underscore **not** used here; contrast `upsert_student` below) |
| `fee_type` | string | **yes** | `registration` or `course` |
| `requested_intake_id` | int | no | **`intakeId`** from feed; preferred |
| `requested_cohort_id` | int | no | Deprecated alias for `requested_intake_id` |

**Not accepted:** `programme_id` — will be rejected/ignored by Moodle parameter validation.

### Response (success)

Flat object (not academic envelope):

```json
{
  "ok": true,
  "reference": "BTI-FEES-1-1733820000-abc",
  "payment_reference": "BTI-FEES-1-1733820000-abc",
  "authorization_url": "https://checkout.paystack.com/xxxxxxxx",
  "access_code": "xxxxxxxx",
  "amount": 200000,
  "currency": "KES",
  "expires_at": "2026-12-11T12:00:00+00:00",
  "paystack_public_key": "pk_live_xxxx",
  "reused": 0
}
```

| Field | Meaning |
|-------|---------|
| **`authorization_url`** | **Paystack hosted checkout URL** — redirect the applicant here |
| `access_code` | Paystack access code (optional client-side use) |
| `amount` | **Minor units** (authoritative; equals charged amount) |
| `reference` / `payment_reference` | **Moodle payment attempt ref** (Paystack transaction ref); **not** the CMS `application_reference` |
| `reused` | `1` if a pending attempt was resumed |

### Paystack return URL

After payment, Paystack returns the user to:

`{admissions_checkout_return_url}?reference={reference}`

Default `admissions_checkout_return_url`: **`https://bti.ac.ke/apply/status`**

Override: *Site administration → Plugins → Local plugins → BTI Portal → Admissions checkout return URL*.

The query param is the **Moodle/Paystack payment `reference`**, not `application_reference`. The website should verify payment via Paystack/Moodle using that ref, while callbacks use `reference` = application id.

### Errors

Invalid parameters throw Moodle `invalid_parameter_exception` (REST error payload).

Business rules (examples): registration already paid; course before registration; intake closed.

---

## `local_btiportal_upsert_student` (admissions fields)

**Capability:** `local/btiportal:managestudentfees`

| Parameter | Stored | Required for admissions checkout |
|-----------|--------|----------------------------------|
| `programme_id` | profile | **yes** (id from catalogue `id`) |
| `application_reference` | `local_btiportal_admissions_application` | **yes** (must match checkout) |
| `requested_intake_id` | `requestedcohortid` on application | recommended (fee overrides + callbacks) |
| `requested_cohort_id` | alias of above | optional |
| `academic_year` | profile `academicyearid` | **no** for checkout (default 0 ok) |
| `semester` | profile `semesterid` | **no** for checkout |

Checkout only requires a valid Moodle user linked to the application record (created/updated via upsert when `application_reference` is non-empty).

**Naming summary**

| API | Programme parameter name |
|-----|-------------------------|
| `upsert_student` | **`programme_id`** |
| `initialize_admissions_fee_payment` | **`programmeid`** |

### Response

```json
{ "ok": true, "userid": 123 }
```

---

## `local_btiportal_finalize_admissions_intake`

Called by CMS after approval + verified **course** fee. Triggers **`cohort_assigned`** when access is enabled (see callbacks).

| Parameter | Required |
|-----------|----------|
| `application_reference` | yes |
| `intake_id` | no (uses saved `requested_intake_id`) |

---

## Moodle → CMS callbacks (signed POST)

**Header:** `X-BTI-Signature: sha256=<HMAC-SHA256(raw UTF-8 JSON body, secret)>`

**Correlation**

| JSON field | Value |
|------------|--------|
| `reference` | **CMS `application_reference`** |
| `paymentReference` | Present on **registration** / **course** only — Moodle/Paystack **payment attempt** ref |

### Secret precedence (highest first)

1. Plugin setting `admissions_fees_callback_secret` (non-empty wins)
2. `BTI_ADMISSIONS_FEES_CALLBACK_SECRET`
3. `LMS_FEES_CALLBACK_SECRET`

URL precedence: `admissions_fees_callback_url` → `BTI_ADMISSIONS_FEES_CALLBACK_URL` → `LMS_FEES_CALLBACK_URL`.

**Do not share secret values in chat** — configure via Moodle admin or server env only.

### Retry behaviour

`post_json` retries up to **3** attempts with **1s, 2s** backoff on non-2xx HTTP. No durable queue; failed callbacks are logged via `debugging()` only.

### Event order (admissions)

1. **`registration`** — after verified Paystack registration fee (`feeType: "registration"`)
2. **`course`** — after verified initial course fee (`feeType: "course"`) — does **not** enrol programme container
3. **`cohort_assigned`** — after `finalize_admissions_intake` (`feeType: "cohort_assigned"`, `accessReady: true`)

Separate stream: **`tuition`** — portal semester tuition (`set_fees_paid` / student Paystack), not admissions `course`.

### 1. Registration paid

```json
{
  "feeType": "registration",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "applicant@example.com",
  "paidAt": "2026-12-10T10:00:00.000Z",
  "source": "paystack",
  "paymentReference": "BTI-FEES-1-1733820000-abc",
  "intakeId": 7
}
```

`intakeId` included when saved on the application.

### 2. Initial course fee paid

```json
{
  "feeType": "course",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "applicant@example.com",
  "paidAt": "2026-12-10T11:00:00.000Z",
  "source": "paystack",
  "paymentReference": "BTI-FEES-1-1733823600-def",
  "intakeId": 7
}
```

### 3. Intake assigned + access ready

```json
{
  "feeType": "cohort_assigned",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "intakeId": 7,
  "intakeName": "January 2027",
  "intakeStartDate": "2027-01-01",
  "intakeEndDate": "2027-06-30",
  "accessReady": true,
  "moodleCohortId": 42
}
```

No `paymentReference` on this event.

### 4. Semester tuition (non-admissions)

```json
{
  "feeType": "tuition",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "student@example.com",
  "admissionReference": "BTI/APP/2026/0042",
  "source": "paystack",
  "paidAt": "2026-12-10T12:00:00.000Z",
  "paymentReference": "BTI-FEES-..."
}
```

`source` may be `paystack`, `mpesa`, or `manual`.