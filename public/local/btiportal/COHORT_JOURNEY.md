# Programme cohorts and academic journey

After upgrading the plugin, existing intake rows receive a permanent cohort code.
Codes use the programme code, intake start year and a sequence within the programme.
The sequence continues across years. Existing intake IDs, names, payments and enrolments
are preserved. Undated intakes use UNDATED until reviewed. Codes remain unchanged when
dates or names are edited.

## Administration

Under Site administration, open Programme cohorts to review codes. Create intakes
through the existing admissions intake workflow. For short courses, save the total
fee and deposit and provision the intake course from its master. For semester-based
programmes, configure the curriculum, academic periods, course offerings and fees.

Student progression previews the next curriculum placement. Configure institutional
progression rules and Moodle course completion first. An administrator reviews the
target and records approval before progression and enrolment. Review any enrolment
follow-up warning.

Student graduation reviews the final curriculum placement and required intake course
completion. A configured course pass mark is checked when present. Short courses
require the saved total to be paid. The administrator must confirm final results,
electives, finance clearance and other institutional requirements before recording
graduation. The decision and approval reference are saved to academic history.
Learners can open My academic journey and download a graduation statement after
the decision. The statement is not an external awarding-body certificate.

## Staging verification

1. Back up the database and upgrade a staging copy first.
2. Check existing intake IDs and payments remain unchanged and codes are populated.
3. Create two intakes for one programme and confirm distinct codes on the website.
4. Test a short-course deposit, course access, balance payment and completion.
5. Test semester progression and promotion with approved rules and completed courses.
6. Confirm incomplete results prevent progression and graduation.
7. Record an approved graduation and verify academic history and the learner statement.
