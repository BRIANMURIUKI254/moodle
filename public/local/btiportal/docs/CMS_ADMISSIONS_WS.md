# Admissions CMS ↔ Moodle contract (`local_btiportal`)

**Exact request/response field names:** [CMS_ADMISSIONS_WS_SCHEMAS.md](./CMS_ADMISSIONS_WS_SCHEMAS.md)

Moodle is **authoritative** for fee amounts, Paystack checkout, and payment verification. Admissions fees are **separate** from enrolled-student **semester tuition** (portal `initialize_fees_payment` / `set_fees_paid`).

## Identity: application reference

| Field | Role |
|--------|------|
| **`application_reference`** | Stable CMS application id (e.g. `BTI/APP/2026/0042`). Passed on upsert and checkout; returned as **`reference`** on all admissions callbacks. |
| **Paystack / Moodle payment ref** | Generated per checkout attempt (`reference` / `payment_reference` from `initialize_admissions_fee_payment`). Returned as **`paymentReference`** on fee callbacks. |

CMS should match payments to applications using **`reference`** (= `application_reference`), not the gateway reference alone.

## Identity: admissions intake (`intakeId`)

| Concept | Implementation |
|---------|----------------|
| **Canonical ID** | Integer **`intakeId`** = `local_btiportal_programme_cohort.id` (first-class intake row). |
| **Optional link** | `moodleCohortId` = native Moodle cohort used for membership sync (informational; **do not** use for CMS selection). |

Same **`intakeId`** appears in:

1. Programme feed `cohorts[].intakeId`
2. `upsert_student.requested_intake_id` / checkout `requested_intake_id`
3. Fee callbacks `intakeId` (when saved on the application)
4. `cohort_assigned` callback `intakeId`

Legacy: `requested_cohort_id` is an alias for `requested_intake_id`. Passing Moodle `{cohort}.id` still resolves if mapped on the programme intake row.

## HMAC secret

Moodle reads the callback secret in this order:

1. Plugin setting `admissions_fees_callback_secret`
2. Environment **`BTI_ADMISSIONS_FEES_CALLBACK_SECRET`**
3. Environment **`LMS_FEES_CALLBACK_SECRET`** ← website name supported; no CMS change required if already set on the Moodle host.

Callback URL: `admissions_fees_callback_url`, or env `BTI_ADMISSIONS_FEES_CALLBACK_URL` / **`LMS_FEES_CALLBACK_URL`**.

Header: `X-BTI-Signature: sha256=<HMAC-SHA256(raw JSON body, secret)>`.

## End-to-end flow (test applicant)

1. **Catalogue** — `local_btiportal_list_programmes_for_website`
2. **Provision user** — `local_btiportal_upsert_student` + `application_reference` + `requested_intake_id`
3. **Registration fee** — `initialize_admissions_fee_payment` (`fee_type=registration`) → Paystack → Moodle verifies → callback `feeType: registration`
4. **Admission approval** — CMS only (no Moodle WS)
5. **Initial course fee** — `initialize_admissions_fee_payment` (`fee_type=course`) → Paystack → callback `feeType: course` (**no** programme container enrol, **no** `cohort_assigned`)
6. **Intake + access** — `local_btiportal_finalize_admissions_intake` → Moodle assigns intake, enables learning access → callback `feeType: cohort_assigned` with `accessReady: true`

Semester tuition for continuing students remains the existing portal flow; its callback uses **`feeType: tuition`** (not admissions `course`).

---

## Web service: programme feed

**`local_btiportal_list_programmes_for_website`**

| Parameter | Type | Default |
|-----------|------|---------|
| `status` | string | `active` |

**Response** (`success` envelope as other academic APIs):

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
        "feeAmount": "KES 120,000",
        "registrationFee": "KES 2,000",
        "initialCourseFee": "KES 15,000",
        "paymentArrangement": "Pay registration first, then initial course fee after admission.",
        "cohorts": [
          {
            "intakeId": 7,
            "name": "January 2027",
            "startDate": "2027-01-01",
            "endDate": "2027-06-30",
            "status": "open",
            "registrationFee": "",
            "initialCourseFee": "",
            "paymentArrangement": "",
            "deliveryMode": "online",
            "moodleCohortId": 42
          }
        ]
      }
    ]
  }
}
```

Display fee strings are derived from Moodle minor units (same base as Paystack). Empty cohort fee fields mean “use programme default”.

**Capability:** `local/btiportal:viewacademic` · Service: `bti_portal_api`

---

## Web service: registration / initial course checkout

**`local_btiportal_initialize_admissions_fee_payment`**

| Parameter | Required | Notes |
|-----------|----------|--------|
| `userid` | yes | Applicant Moodle user id |
| `application_reference` | yes | Same as CMS application id |
| `programmeid` | yes | `local_btiportal_programme.id` |
| `fee_type` | yes | `registration` or `course` |
| `requested_intake_id` | no | `intakeId`; required for correct cohort fee overrides |
| `requested_cohort_id` | no | Deprecated alias |

**Response:**

```json
{
  "ok": true,
  "reference": "BTI-FEES-abc123",
  "payment_reference": "BTI-FEES-abc123",
  "authorization_url": "https://checkout.paystack.com/...",
  "access_code": "...",
  "amount": 200000,
  "currency": "KES",
  "expires_at": "2026-12-11T09:00:00+00:00",
  "paystack_public_key": "pk_live_...",
  "reused": 0
}
```

- **`amount`**: minor units (authoritative; do not trust client-side amounts).
- **`course`** checkout requires registration already paid in Moodle.
- Successful Paystack completion does **not** finalize intake for `course`.

**Capability:** `local/btiportal:managestudentfees`

---

## Web service: upsert applicant

**`local_btiportal_upsert_student`** — see existing calendar/programme params; additionally:

| Parameter | Notes |
|-----------|--------|
| `application_reference` | Stored on `local_btiportal_admissions_application` |
| `requested_intake_id` | Selected `intakeId` |

Does not enrol programme container or grant learning access.

---

## Web service: finalize intake (post-approval)

**`local_btiportal_finalize_admissions_intake`**

| Parameter | Required | Notes |
|-----------|----------|--------|
| `application_reference` | yes | |
| `intake_id` | no | Defaults to saved `requested_intake_id`; use to override after approval |

**Preconditions:** registration paid, initial course fee paid.

**Effects:** Moodle cohort membership (if configured), student profile intake fields, semester paid for intake period, programme container enrolment.

**Response:**

```json
{
  "ok": true,
  "intakeId": 7,
  "access_ready": 1,
  "newly_finalized": 1
}
```

`newly_finalized: 0` on idempotent retry (no second `cohort_assigned` callback).

---

## Callbacks (Moodle → CMS)

### Registration paid

```json
{
  "feeType": "registration",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "applicant@example.com",
  "paidAt": "2026-11-21T12:00:00.000Z",
  "source": "paystack",
  "paymentReference": "BTI-FEES-abc123",
  "intakeId": 7
}
```

### Initial course fee paid

```json
{
  "feeType": "course",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "applicant@example.com",
  "paidAt": "2026-11-21T14:00:00.000Z",
  "source": "paystack",
  "paymentReference": "BTI-FEES-def456",
  "intakeId": 7
}
```

### Intake assigned + access ready

Only after `finalize_admissions_intake` succeeds.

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

### Semester tuition (existing students — separate)

```json
{
  "feeType": "tuition",
  "reference": "BTI/APP/2026/0042",
  "userid": 123,
  "email": "student@example.com",
  "admissionReference": "BTI/APP/2026/0042",
  "source": "paystack",
  "paidAt": "2026-11-21T12:00:00.000Z",
  "paymentReference": "..."
}
```

---

## Admin configuration (Moodle)

1. **Upgrade** plugin to **2026112408+** (`php admin/cli/upgrade.php`).
2. **UI** — *Site administration → Plugins → Local plugins → Admissions fees and intakes* (`/local/btiportal/admissions_fees.php`): programme fees (major units in the form) and intakes (`intakeId` shown in the list).
3. **Programme fees** (or DB) — `local_btiportal_programme`: `registrationfeeamount`, `initialcoursefeeamount`, `paymentarrangement` (minor units).
4. **Intakes** (or DB) — `local_btiportal_programme_cohort`:
   - `programmeid`, `name`, `startdate`/`enddate` (unix), `status=open`
   - `academicyearid`, `semesterid` for access gate
   - optional `moodlecohortid`, per-intake fee overrides
5. **Paystack** — existing BTI Portal Paystack settings (live keys).
6. **Callbacks** — URL + secret (or `LMS_FEES_CALLBACK_*` on server env).
7. **Optional** — `admissions_checkout_return_url` for post-Paystack browser return.
8. **Token** — `php local/btiportal/cli/verify_cms_moodle_token.php --username=cms.service`

**Fees gate:** keep `feesgate_enabled` off until portal browser checks are validated.

---

## Other WS (unchanged)

`list_programmes`, `list_academic_years`, `list_semesters`, `set_fees_paid` — see prior sections in repo history. Use **`iscurrent=1`** ids for upsert calendar fields.

Verify token capabilities:

- `managestudentfees` — upsert, admissions checkout, finalize intake, `set_fees_paid`
- `viewacademic` — programme feed