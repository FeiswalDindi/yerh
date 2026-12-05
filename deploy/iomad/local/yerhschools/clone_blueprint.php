<?php
// Platform Administrator tool: Duplicate a Kenyan School Blueprint (classes/departments + starter courses)
// into any onboarded school in IOMAD with one click (strictly Site Admin only, zero IOMAD core edits).

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/blueprint_helper.php');

use local_yerhschools\blueprint_helper;

require_login();
if (! is_siteadmin()) {
    throw new \moodle_exception('nopermissions', 'error', '', 'duplicate school blueprints');
}

$sourceId = optional_param('source', 0, PARAM_INT);
$targetId = optional_param('target', 0, PARAM_INT);

$allCompanies = $DB->get_records('local_iomad_companies', null, 'name ASC', 'id, name, shortname, code, suspended');
$blueprints = [];
$schools = [];
foreach ($allCompanies as $c) {
    $sn = strtolower((string) $c->shortname);
    if (str_starts_with($sn, 'tpl_') || str_starts_with($sn, 'tpl-')) {
        $blueprints[(int) $c->id] = $c;
    } else {
        $schools[(int) $c->id] = $c;
    }
}

if ($sourceId <= 0 && ! empty($blueprints)) {
    $firstBp = reset($blueprints);
    $sourceId = (int) $firstBp->id;
}
if ($targetId <= 0 && ! empty($SESSION->currenteditingcompany) && isset($schools[(int) $SESSION->currenteditingcompany])) {
    $targetId = (int) $SESSION->currenteditingcompany;
}

$result = null;
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey(optional_param('sesskey', '', PARAM_RAW))) {
    $sourceId = required_param('source', PARAM_INT);
    $targetId = required_param('target', PARAM_INT);
    $cloneDepartments = (bool) optional_param('clone_departments', 0, PARAM_INT);
    $cloneCourses = (bool) optional_param('clone_courses', 0, PARAM_INT);
    $selectedCourses = optional_param_array('course_ids', [], PARAM_INT);

    try {
        @set_time_limit(300);
        $result = blueprint_helper::clone_blueprint(
            $sourceId,
            $targetId,
            $cloneDepartments,
            $cloneCourses,
            $selectedCourses
        );
        $SESSION->currenteditingcompany = $targetId;
    } catch (\Throwable $e) {
        $errorMessage = $e->getMessage();
    }
}

// Load preview of departments & courses in the currently selected source blueprint.
$previewDepts = [];
$previewCourses = [];
if ($sourceId > 0 && isset($allCompanies[$sourceId])) {
    $rawDepts = $DB->get_records('local_iomad_company_departments', ['companyid' => $sourceId], 'parentid ASC, id ASC');
    $deptById = [];
    foreach ($rawDepts as $d) {
        $deptById[(int) $d->id] = $d;
    }
    foreach ($rawDepts as $d) {
        if ((int) $d->parentid === 0) {
            continue;
        }
        $parent = $deptById[(int) $d->parentid] ?? null;
        $isChild = $parent && (int) $parent->parentid !== 0;
        $previewDepts[] = [
            'name' => (string) $d->name,
            'parent' => $isChild ? (string) $parent->name : '',
        ];
    }

    $previewCourses = $DB->get_records_sql("
        SELECT c.id, c.fullname, c.shortname, d.name AS deptname
        FROM {local_iomad_company_courses} cc
        JOIN {course} c ON c.id = cc.courseid
        LEFT JOIN {local_iomad_company_departments} d ON d.id = cc.departmentid
        WHERE cc.companyid = :cid
        ORDER BY cc.id ASC
    ", ['cid' => $sourceId]);
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/yerhschools/clone_blueprint.php', array_filter(['source' => $sourceId, 'target' => $targetId])));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Duplicate School Blueprint · YERH Schools');
$PAGE->set_heading('Duplicate Kenyan School Blueprint');

echo $OUTPUT->header();
?>
<div style="max-width: 960px; margin: 0 auto;">
  <div class="alert alert-info" style="border-left: 4px solid #192c57; background: #f4f7fc; color: #192c57;">
    <strong>How this works:</strong> Pick a Master Blueprint (Kenyan 2026 Secondary / Senior School or Primary / Junior School — or any existing school you already structured) and duplicate its <strong>classes/departments</strong> and <strong>starter subjects</strong> into any target school. Existing departments and already-cloned courses are safely skipped and never overwritten.
  </div>

  <?php if ($errorMessage !== ''): ?>
    <div class="alert alert-danger" role="alert"><strong>Error:</strong> <?php echo s($errorMessage); ?></div>
  <?php endif; ?>

  <?php if ($result !== null): ?>
    <div class="alert alert-success" role="status" style="border-left: 4px solid #15803d;">
      <h4 style="margin-top:0;">Blueprint duplicated into <?php echo s($result['target_name']); ?></h4>
      <ul style="margin-bottom: 12px;">
        <li><strong>Classes / Departments created:</strong> <?php echo count($result['departments_created']); ?>
          <?php if (! empty($result['departments_skipped'])): ?>
            (<?php echo count($result['departments_skipped']); ?> already existed and were kept untouched)
          <?php endif; ?>
        </li>
        <li><strong>Starter Subjects cloned:</strong> <?php echo count($result['courses_created']); ?>
          <?php if (! empty($result['courses_skipped'])): ?>
            (<?php echo count($result['courses_skipped']); ?> already existed and were skipped)
          <?php endif; ?>
        </li>
      </ul>
      <?php if (! empty($result['courses_created'])): ?>
        <div style="margin-bottom: 12px;">
          <strong>Cloned subjects:</strong>
          <ul style="margin: 6px 0 0 18px;">
            <?php foreach ($result['courses_created'] as $cc): ?>
              <li>
                <a href="<?php echo (new moodle_url('/course/view.php', ['id' => $cc['id']]))->out(true); ?>">
                  <?php echo s($cc['fullname']); ?>
                </a>
                <code><?php echo s($cc['shortname']); ?></code>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <?php if (! empty($result['courses_failed'])): ?>
        <div class="text-danger" style="margin-bottom:10px;">
          <strong>Notes:</strong> <?php echo s(implode('; ', $result['courses_failed'])); ?>
        </div>
      <?php endif; ?>
      <a class="btn btn-primary" href="<?php echo (new moodle_url('/my/'))->out(true); ?>">
        Open <?php echo s($result['target_name']); ?> in Dashboard
      </a>
    </div>
  <?php endif; ?>

  <form method="get" action="" class="card mb-4" style="border: 1px solid #d7dfec;">
    <div class="card-body">
      <div class="row g-3 align-items-end">
        <div class="col-md-6">
          <label class="form-label fw-bold" for="bp-source">1. Source Blueprint (or template school)</label>
          <select id="bp-source" name="source" class="form-control form-select" onchange="this.form.submit()">
            <?php if (! empty($blueprints)): ?>
              <optgroup label="YERH Official Kenyan Blueprints">
                <?php foreach ($blueprints as $bp): ?>
                  <option value="<?php echo (int) $bp->id; ?>" <?php echo (int) $bp->id === $sourceId ? 'selected' : ''; ?>>
                    <?php echo s($bp->name); ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php if (! empty($schools)): ?>
              <optgroup label="Or clone from an existing school">
                <?php foreach ($schools as $sch): ?>
                  <option value="<?php echo (int) $sch->id; ?>" <?php echo (int) $sch->id === $sourceId ? 'selected' : ''; ?>>
                    <?php echo s($sch->name); ?> (<?php echo s($sch->shortname); ?>)
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-bold" for="bp-target-preview">2. Target School</label>
          <select id="bp-target-preview" name="target" class="form-control form-select" onchange="this.form.submit()">
            <option value="0">-- Select target school --</option>
            <?php foreach ($schools as $sch): ?>
              <option value="<?php echo (int) $sch->id; ?>" <?php echo (int) $sch->id === $targetId ? 'selected' : ''; ?>>
                <?php echo s($sch->name); ?> (<?php echo s($sch->shortname); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
  </form>

  <form method="post" action="" class="card" style="border: 1px solid #d7dfec;">
    <input type="hidden" name="sesskey" value="<?php echo s(sesskey()); ?>">
    <input type="hidden" name="source" value="<?php echo (int) $sourceId; ?>">
    <input type="hidden" name="target" value="<?php echo (int) $targetId; ?>">
    <div class="card-body">
      <div class="row g-4">
        <div class="col-md-5">
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="clone_departments" value="1" id="chk-depts" checked>
            <label class="form-check-label fw-bold" for="chk-depts">
              Duplicate Classes &amp; Departments (<?php echo count($previewDepts); ?>)
            </label>
          </div>
          <div style="max-height: 360px; overflow-y: auto; border: 1px solid #e2e8f0; padding: 10px 14px; background: #fafbfe; font-size: 13.5px;">
            <?php if (empty($previewDepts)): ?>
              <em>No sub-departments in this source.</em>
            <?php else: ?>
              <?php foreach ($previewDepts as $d): ?>
                <div style="padding: 3px 0; <?php echo $d['parent'] !== '' ? 'padding-left: 18px; color: #334155;' : 'font-weight: 700; color: #192c57; margin-top: 6px;'; ?>">
                  <?php echo $d['parent'] !== '' ? '↳ ' : ''; ?><?php echo s($d['name']); ?>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="col-md-7">
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="clone_courses" value="1" id="chk-courses" checked>
            <label class="form-check-label fw-bold" for="chk-courses">
              Duplicate Starter Subjects / Courses (<?php echo count($previewCourses); ?>)
            </label>
          </div>
          <div style="max-height: 360px; overflow-y: auto; border: 1px solid #e2e8f0; padding: 10px 14px; background: #fafbfe; font-size: 13.5px;">
            <?php if (empty($previewCourses)): ?>
              <em>No courses in this source yet.</em>
            <?php else: ?>
              <?php foreach ($previewCourses as $c): ?>
                <label style="display:flex; align-items:flex-start; gap:8px; padding:4px 0; cursor:pointer;">
                  <input type="checkbox" name="course_ids[]" value="<?php echo (int) $c->id; ?>" checked style="margin-top:4px;">
                  <span>
                    <strong><?php echo s($c->fullname); ?></strong>
                    <span style="color:#64748b; font-size:12px;">
                      (<?php echo s($c->shortname); ?><?php echo $c->deptname ? ' · ' . s($c->deptname) : ''; ?>)
                    </span>
                  </span>
                </label>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="mt-4 d-flex gap-3 align-items-center flex-wrap">
        <button type="submit" class="btn btn-primary btn-lg" <?php echo ($sourceId <= 0 || $targetId <= 0) ? 'disabled' : ''; ?>>
          Duplicate Blueprint to Selected School
        </button>
        <a class="btn btn-outline-secondary" href="<?php echo (new moodle_url('/my/'))->out(true); ?>">
          Back to Dashboard
        </a>
        <?php if ($targetId <= 0): ?>
          <span class="text-muted small">Select a target school above to enable duplication.</span>
        <?php endif; ?>
      </div>
    </div>
  </form>
</div>
<?php
echo $OUTPUT->footer();
