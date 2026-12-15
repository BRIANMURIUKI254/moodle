# Admissions CMS ↔ Moodle contract (`local_btiportal`)

**Exact request/response field names:** [CMS_ADMISSIONS_WS_SCHEMAS.md](./CMS_ADMISSIONS_WS_SCHEMAS.md)

Moodle is **authoritative** for fee amounts, Paystack checkout, and payment verification. Admissions fees are **separate** from enrolled-student **semester tuition** (portal `initialize_fees_payment` / `set_fees_paid`).

**Production enrolment path:** applicants enter via the **apply website** (CMS), not the portal **Admit student** wizard. Cohort/intake testing must follow the flow below end to end, or the equivalent WS sequence with the CMS service token.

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
| `requested_intake_id` | Selected `intakeId` from programme feed `cohorts[].intakeId` |

When `requested_intake_id` resolves, Moodle stores **`programmecohortid`** on the student profile and copies intake name / access-gate year-semester / optional intake **curriculum override** (plugin **2026112416+**). Does **not** enrol unit Moodle courses or grant full learning access until **finalize** (and may still need `year_of_study` for curriculum semester — see [CMS_APPLY_ROLLOUT.md](./CMS_APPLY_ROLLOUT.md)).

---

## Web service: finalize intake (post-approval)

**`local_btiportal_finalize_admissions_intake`**

| Parameter | Required | Notes |
|-----------|----------|--------|
| `application_reference` | yes | |
| `intake_id` | no | Defaults to saved `requested_intake_id`; use to override after approval |

**Preconditions:** registration paid, initial course fee paid.

**Effects (2026112416+):** Moodle cohort membership (if intake has `moodlecohortid`), **`programmecohortid`** + intake label on profile, semester marked paid for intake access-gate period, **programme container** enrolment, **pathway enrol** on mapped unit courses (when profile has curriculum placement), **cohort-sync** enrol instances on unit courses, **per-intake Moodle groups** on shared unit shells (`idnumber` `btiportal:intake:{intakeId}`).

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

## Testing cohort / intake (website applicants)

Use **two open intakes** on the same programme (different names; link **different Moodle cohorts** if you test cohort-sync). Configure intakes in portal **`/admin/admissions`** or Moodle `admissions_fees.php`.

### A. Preconditions

1. Plugin upgraded to **2026112416+** (`programmecohortid`, intake `curriculumid`, timetable intake scope).
2. CMS service token passes `php local/btiportal/cli/verify_cms_moodle_token.php --username=…`.
3. Programme feed shows both intakes: `local_btiportal_list_programmes_for_website`.
4. CMS sends **`requested_intake_id`** = chosen `cohorts[].intakeId` on apply (`upsert_student`) and keeps the same id through checkout.
5. CMS upsert should include **`year_of_study: 1`** plus current **`academic_year`** / **`semester`** ids from Moodle (see [CMS_APPLY_ROLLOUT.md](./CMS_APPLY_ROLLOUT.md)) so unit pathway enrol works right after finalize.

### B. Happy path (real apply site)

| Step | Who | Check |
|------|-----|--------|
| 1 | Applicant | Pick programme + **intake** on apply site (must match feed `intakeId`). |
| 2 | CMS | After Moodle user created, `upsert_student` with `application_reference`, `programme_id`, `requested_intake_id`, calendar fields, `year_of_study`. |
| 3 | Applicant | Pay **registration** → CMS receives callback `feeType: registration` with `intakeId`. |
| 4 | CMS | Admission approved (business step). |
| 5 | Applicant | Pay **initial course fee** → callback `feeType: course` (**no** `cohort_assigned` yet). |
| 6 | CMS | Call **`finalize_admissions_intake`** (`application_reference`, optional `intake_id` override). |
| 7 | CMS | Callback `feeType: cohort_assigned`, `accessReady: true`, `intakeId`, `moodleCohortId`. |
| 8 | Student | Log into **BTI LMS portal** → courses/timetable/assignments per fees gate. |

### C. Moodle-side verification (after step 6)

Run for the applicant `userid`:

| Check | Where |
|-------|--------|
| `programmecohortid` = selected intake | Profile row / `get_student_academic_profile` |
| Member of intake Moodle cohort | Site → Cohorts |
| Enrolled on **programme container** | Participants |
| Unit course enrol + cohort-sync method (if cohort linked) | Course → Enrolment methods |
| Group `btiportal:intake:{id}` on unit course | Course → Groups |

### D. Intake-only timetable

1. Admin publishes a **published** timetable row for a shared unit with **`programmecohortid`** = intake A only.
2. Website applicant on intake A sees it in portal timetable; applicant on intake B does **not** (both still see rows with intake `0`).

### E. WS-only smoke (no browser apply)

With CMS token, replay steps 2 → 6 for two test users differing only by `requested_intake_id`, then run checks in **C** and **D**. Use Paystack test mode or mark fees paid in Moodle dev only if your environment allows bypassing real checkout.

### F. Portal Admit student

Optional for staff-created records; **not** the production path. Website tests in **B–E** are authoritative for go-live.

---

## Admin configuration (Moodle)

1. **Upgrade** plugin to **2026112416+** for intake curriculum + cohort course access (`php admin/cli/upgrade.php`).
2. **UI** — **BTI LMS portal:** `/admin/admissions` (admins) or Moodle `/local/btiportal/admissions_fees.php`.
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

### Production callback verification (no secret in output)

On the **production Moodle host** (`api.bticollege.ac.ke`), after upgrade to **2026112417** and setting callback URL + HMAC secret:

```bash
php local/btiportal/cli/report_admissions_integration_status.php
php local/btiportal/cli/report_admissions_integration_status.php --probe --reference=BTI/APP/TEST/PROBE
```

Align secret from server env (same value as CMS `LMS_FEES_CALLBACK_SECRET`; do not commit):

```bash
export LMS_FEES_CALLBACK_SECRET='…'
php local/btiportal/cli/align_admissions_callback_secret.php
```

Or set **Admissions fees callback HMAC secret** under **Site administration → Plugins → Local plugins → BTI Portal** (plugin config overrides env).

Probe success: **HTTP 2xx**, or **400/404** with a business validation body — **not** `401 invalid_signature`.