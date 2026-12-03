<?php
// Simple 4-column Student CSV Importer inside IOMAD for Kenyan Principals & Company Managers.
// CSV format: admission_no,full_name,class_stream,parent_phone

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once(__DIR__ . '/classes/school_auth_helper.php');

use local_yerhschools\school_auth_helper;

require_login();

$context = context_system::instance();
$companyId = 0;

if (class_exists('\iomad')) {
    $companyId = (int) \iomad::get_my_companyid($context, false);
}
if ($companyId < 1 && ! empty($SESSION->currenteditingcompany)) {
    $companyId = (int) $SESSION->currenteditingcompany;
}

$isAllowed = is_siteadmin()
    || has_capability('local/yerhschools:importstudents', $context)
    || ($companyId > 0 && $DB->record_exists_select(
        school_auth_helper::company_users_table(),
        'companyid = :cid AND userid = :uid AND managertype > 0',
        ['cid' => $companyId, 'uid' => (int) $USER->id]
    ));

if (! $isAllowed) {
    throw new \required_capability_exception($context, 'local/yerhschools:importstudents', 'nopermissions', '');
}

$company = $companyId > 0 ? $DB->get_record(school_auth_helper::company_table(), ['id' => $companyId]) : null;

if (optional_param('template', 0, PARAM_INT) === 1) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="yerh-students-template.csv"');
    echo "admission_no,full_name,class_stream,parent_phone\n";
    echo "1045,Brian Otieno,Form 3 North,0712345678\n";
    echo "1046,Faith Wanjiku,Form 3 North,0723456789\n";
    echo "2011,Kevin Mutua,Grade 7 East,+254734567890\n";
    exit;
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/yerhschools/import_students.php'));
$PAGE->set_title(get_string('importstudents', 'local_yerhschools'));
$PAGE->set_heading($company ? format_string($company->name) . ' · Import Students' : 'Import Students');

$summary = null;
$uploadError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey() && $company) {
    $enrolCourseIds = optional_param_array('courseids', [], PARAM_INT);
    if (empty($_FILES['csvfile']['tmp_name']) || ! is_uploaded_file($_FILES['csvfile']['tmp_name'])) {
        $uploadError = 'Select a CSV file to upload.';
    } else {
        $handle = fopen($_FILES['csvfile']['tmp_name'], 'r');
        if (! $handle) {
            $uploadError = 'Could not read the uploaded CSV file.';
        } else {
            $header = fgetcsv($handle);
            $created = 0;
            $updated = 0;
            $skipped = [];
            $rowNum = 1;

            $manualEnrol = enrol_get_plugin('manual');

            while (($row = fgetcsv($handle)) !== false) {
                $rowNum++;
                if (count($row) < 4) {
                    $skipped[] = "Row {$rowNum}: Expected 4 columns (admission_no, full_name, class_stream, parent_phone).";
                    continue;
                }

                $admRaw = trim((string) $row[0]);
                $fullName = trim((string) $row[1]);
                $classStream = trim((string) $row[2]);
                $phoneRaw = trim((string) $row[3]);

                $cleanAdm = school_auth_helper::clean_admission_number($admRaw);
                $phone = school_auth_helper::normalize_kenya_phone($phoneRaw);

                if ($cleanAdm === '' || $fullName === '' || strlen($phone) < 8) {
                    $skipped[] = "Row {$rowNum}: Missing valid admission number, student name, or parent phone.";
                    continue;
                }

                $parts = preg_split('/\s+/', $fullName, 2, PREG_SPLIT_NO_EMPTY);
                $firstName = $parts[0] ?? $fullName;
                $lastName = $parts[1] ?? $cleanAdm;

                $username = school_auth_helper::student_username((string) $company->shortname, $admRaw);
                $email = school_auth_helper::student_placeholder_email((string) $company->shortname, $admRaw);
                $departmentId = school_auth_helper::ensure_department((int) $company->id, $classStream);

                $existing = $DB->get_record('user', ['username' => $username, 'deleted' => 0]);
                if ($existing) {
                    $existing->firstname = $firstName;
                    $existing->lastname = $lastName;
                    $existing->phone1 = $phone;
                    $existing->idnumber = $admRaw;
                    $existing->department = $classStream;
                    $existing->password = hash_internal_user_password($phone);
                    $existing->timemodified = time();
                    user_update_user($existing, false, false);
                    $userId = (int) $existing->id;
                    $updated++;
                } else {
                    $newUser = new \stdClass();
                    $newUser->auth = 'manual';
                    $newUser->confirmed = 1;
                    $newUser->mnethostid = $CFG->mnet_localhost_id;
                    $newUser->username = $username;
                    $newUser->password = hash_internal_user_password($phone);
                    $newUser->firstname = $firstName;
                    $newUser->lastname = $lastName;
                    $newUser->email = $email;
                    $newUser->phone1 = $phone;
                    $newUser->idnumber = $admRaw;
                    $newUser->department = $classStream;
                    $newUser->city = ! empty($company->city) ? $company->city : 'Nairobi';
                    $newUser->country = ! empty($company->country) ? $company->country : 'KE';
                    $userId = (int) user_create_user($newUser, false, false);
                    $created++;
                }

                // Assign student to school company & class/stream department.
                $cuTable = school_auth_helper::company_users_table();
                $cu = $DB->get_record($cuTable, ['companyid' => (int) $company->id, 'userid' => $userId]);
                if ($cu) {
                    $cu->departmentid = $departmentId;
                    $DB->update_record($cuTable, $cu);
                } else {
                    $DB->insert_record($cuTable, (object) [
                        'companyid' => (int) $company->id,
                        'userid' => $userId,
                        'departmentid' => $departmentId,
                        'managertype' => 0,
                        'educator' => 0,
                        'suspended' => 0,
                    ]);
                }

                // Optional course enrolments for selected holiday subjects.
                if ($manualEnrol && ! empty($enrolCourseIds)) {
                    $studentRole = $DB->get_record('role', ['shortname' => 'student']);
                    $roleId = $studentRole ? (int) $studentRole->id : 5;
                    foreach ($enrolCourseIds as $cid) {
                        $instance = $DB->get_record('enrol', ['courseid' => (int) $cid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
                        if ($instance) {
                            $manualEnrol->enrol_user($instance, $userId, $roleId);
                        }
                    }
                }
            }
            fclose($handle);

            $summary = [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
            ];
        }
    }
}

$companyCourses = [];
if ($company) {
    $ccTable = school_auth_helper::company_courses_table();
    $companyCourses = $DB->get_records_sql(
        "SELECT c.id, c.fullname, c.shortname
           FROM {course} c
           JOIN {{$ccTable}} cc ON cc.courseid = c.id
          WHERE cc.companyid = :cid AND c.id <> 1
          ORDER BY c.fullname ASC",
        ['cid' => (int) $company->id]
    );
}

echo $OUTPUT->header();

if (! $company) {
    echo $OUTPUT->notification('Select a school company in IOMAD before importing students.', 'warning');
    echo $OUTPUT->footer();
    exit;
}

if ($uploadError !== '') {
    echo $OUTPUT->notification($uploadError, 'error');
}

if ($summary !== null) {
    echo $OUTPUT->notification(
        "Import finished: {$summary['created']} created, {$summary['updated']} updated, " . count($summary['skipped']) . ' skipped.',
        'success'
    );
    if (! empty($summary['skipped'])) {
        echo '<ul class="alert alert-warning">';
        foreach ($summary['skipped'] as $msg) {
            echo '<li>' . s($msg) . '</li>';
        }
        echo '</ul>';
    }
}
?>
<div class="card p-4" style="max-width: 720px;">
  <h3>Bulk-Import Students for <?php echo s($company->name); ?></h3>
  <p>
    Upload a 4-column CSV with <code>admission_no, full_name, class_stream, parent_phone</code>.
    Students will immediately be able to sign in at
    <strong><?php echo s(! empty($company->hostname) ? 'https://' . $company->hostname : $CFG->wwwroot); ?></strong>
    using their <strong>Admission Number</strong> and <strong>Parent Phone Number</strong>.
  </p>
  <p>
    <a class="btn btn-outline-secondary btn-sm" href="?template=1">Download sample 4-column CSV template</a>
  </p>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="sesskey" value="<?php echo s(sesskey()); ?>">

    <div class="form-group mb-3">
      <label for="csvfile"><strong>Student Roster CSV</strong></label>
      <input type="file" id="csvfile" name="csvfile" accept=".csv,text/csv" class="form-control" required>
    </div>

    <?php if (! empty($companyCourses)): ?>
      <div class="form-group mb-3">
        <label><strong>Auto-enrol imported students into holiday courses (optional)</strong></label>
        <div style="max-height: 220px; overflow-y: auto; border: 1px solid #dee2e6; padding: 10px;">
          <?php foreach ($companyCourses as $course): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="courseids[]" value="<?php echo (int) $course->id; ?>" id="c_<?php echo (int) $course->id; ?>">
              <label class="form-check-label" for="c_<?php echo (int) $course->id; ?>">
                <?php echo s($course->fullname); ?>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-primary">Import Students</button>
  </form>
</div>
<?php
echo $OUTPUT->footer();
