# Intake timetables

Open **Site administration → Plugins → Intake timetable** as an academic administrator.
Select the department, programme intake, lecturer, dates and times. For a semester
programme, also select the active intake course offering. For a short course, leave
the semester offering blank. The intake's configured Moodle course run is used.

Use comma-separated weekdays such as `Mon,Wed` for a recurring session and set
the first and last dates. Leave weekdays blank for a single session. Sessions must
fall within the intake or its semester period. The existing conflict checks report
lecturer and intake overlaps and room warnings.

Save as draft to review a session. Publishing connects the selected lecturer to
the Moodle course. For semester offerings, an existing active assignment is reused
or a co-lecturer assignment is created. For short courses, the published session
links the lecturer to that intake's course run.

Students and lecturers can open **My intake timetable** in Moodle navigation.
Students see published sessions for their own intake and enrolled course. Lecturers
see their published sessions. The existing student and lecturer timetable services
also use the updated filtering.

Cancelling a session preserves its history. Course teaching enrolments and semester
teaching assignments are retained because a lecturer may teach other sessions or
have other work in that course. Review course enrolments separately when a lecturer
leaves an intake. A short-course lecturer without another published session no
longer appears in the portal's intake teaching list.

Published sessions synchronize dated Moodle course calendar events. Changes and
cancellations queue Moodle notifications for the lecturer and enrolled students
in the intake. Moodle cron must run for queued notifications to be delivered.

Lecturers can open **My intake timetable → Mark** for a session that has started.
Academic administrators can also open **Attendance** from Intake timetable.
Students can view recorded marks under **My lecture attendance**. Attendance
stays attached to the original intake and date when a session is cancelled.

After upgrading the plugin, preview existing calendar entries with
`php local/btiportal/cli/sync_lecture_calendar.php` from Moodle's public
directory. Run the same command with `--apply` to synchronize them. This
backfill does not send notifications.

Before rollout, test both delivery models using a test lecturer and student.
Check publication, overlap detection, the student's intake isolation, lecturer
course access, and cancellation in a Moodle test environment.
