# Marking course submissions and issuing certificates

## What the live audit found on 1 December 2026

- Business foundations has one submitted, ungraded Venture Launch Action Plan.
- Business foundations and Growing your business have no course teachers assigned.
- Both assignments have submission notifications disabled.
- Both assignments track completion, but do not currently require a grade. Their passing grade is unset. Submission alone must not be treated as evidence that a teacher has approved the work.
- YERH certificates are issued separately by a platform administrator after YERH records course completion.

A YERH account with the `guest` role is a registered learner. Moodle's anonymous Guest account cannot submit assignments. Learners need their own signed-in account and course enrolment.

## Assign responsibility for marking

1. Open the course in Moodle and choose **Participants → Enrol users**.
2. Select the person responsible for marking and assign **Non-editing teacher**. This permits marking without editing the course. Use **Teacher** when that person also maintains course content.
3. Give public courses a named YERH reviewer and a backup. Institution courses should have institution reviewers. Do not grant institution reviewers teacher access to a shared public course unless they are authorised to see every learner's submissions in that course.
4. If a shared course uses separate groups, assign reviewers to the correct groups and review their permissions. For strict institution separation, use separate institution courses and course-scoped reviewer enrolments.

## Configure each assessed assignment

1. Open the assignment and choose **Settings → Notifications**.
2. Set **Notify graders about submissions** to **Yes** and retain **Notify students** when saving grades. Reviewers must enable the appropriate Moodle email notifications and have a working email address.
3. Under **Completion conditions**, require **Receive a grade**. If successful assessment is required, set the agreed **Grade to pass** and require a passing grade too. Decide the pass mark as part of the course assessment policy.
4. Review **Course completion** and ensure the assignment is a required activity alongside the other required lessons and quiz.

Moodle may warn that changing completion rules unlocks and recalculates existing completion records. Review current learners before saving those changes. These instructions do not change grades or reset existing completion records automatically.

## Mark the submission already waiting

1. As the site administrator or assigned reviewer, open **Business foundations → Venture Launch Action Plan → Submissions**.
2. Filter for work requiring grading. Open **Grade**, read/download the submitted document, enter the assessed mark and feedback, and save with **Notify student** selected.
3. If marking workflow is enabled on a future assignment, move the result to **Released** when review is complete.
4. Check the learner's activity and course completion reports. Verify all required activities and passing grades have been satisfied.
5. Moodle cron processes completion. YERH's scheduled progress sync runs every ten minutes, and opening the learner's YERH course page also refreshes eligible progress.
6. In YERH, open **Admin dashboard → Courses → Enrolments & certificates**. Once completion is recorded and payment/enrolment is confirmed, select **Issue certificate**. The learner can then select **View certificate** on their YERH course page.

Assigning a reviewer or enabling notifications will not necessarily resend an alert for an old submission. Use the Submissions page to clear the existing queue. Agree a marking turnaround time and have the backup reviewer check that queue regularly.

## Moodle references

- [Assignment settings and grader notifications](https://docs.moodle.org/503/en/Creating_an_assignment)
- [Course completion](https://docs.moodle.org/503/en/Course_completion)
- [Guest role](https://docs.moodle.org/503/en/Guest_role)
