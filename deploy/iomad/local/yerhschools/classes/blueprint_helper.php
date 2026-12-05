<?php
namespace local_yerhschools;

defined('MOODLE_INTERNAL') || die();

use core_course_external;
use local_iomad\company;

/**
 * Seeds authentic Kenyan 2026 KICD/CBE + 8-4-4 school blueprint companies in IOMAD
 * and duplicates their class/department hierarchy + starter courses into any target school.
 */
final class blueprint_helper
{
    /**
     * Authoritative 2026 Kenyan High School / Senior School & Primary / Junior School blueprints.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'tpl-secondary' => [
                'name' => 'YERH Secondary & Senior School Blueprint',
                'shortname' => 'tpl-secondary',
                'code' => 'tpl-secondary',
                'city' => 'Nairobi',
                'country' => 'KE',
                'departments' => [
                    [
                        'name' => 'Senior School (CBE Grades 10-12)',
                        'shortname' => 'senior-school',
                        'children' => [
                            ['name' => 'Grade 10 - STEM Pathway', 'shortname' => 'g10-stem'],
                            ['name' => 'Grade 10 - Social Sciences Pathway', 'shortname' => 'g10-social'],
                            ['name' => 'Grade 10 - Arts & Sports Science Pathway', 'shortname' => 'g10-arts'],
                            ['name' => 'Grade 11', 'shortname' => 'grade-11'],
                            ['name' => 'Grade 12', 'shortname' => 'grade-12'],
                        ],
                    ],
                    [
                        'name' => 'Secondary (8-4-4 Forms 3-4)',
                        'shortname' => 'secondary-844',
                        'children' => [
                            ['name' => 'Form 3', 'shortname' => 'form-3'],
                            ['name' => 'Form 4', 'shortname' => 'form-4'],
                        ],
                    ],
                    [
                        'name' => 'Academic Departments',
                        'shortname' => 'academics',
                        'children' => [
                            ['name' => 'Mathematics', 'shortname' => 'mathematics'],
                            ['name' => 'Languages (English & Kiswahili)', 'shortname' => 'languages'],
                            ['name' => 'Sciences (Biology, Chemistry & Physics)', 'shortname' => 'sciences'],
                            ['name' => 'Humanities & Business Studies', 'shortname' => 'humanities'],
                            ['name' => 'Applied, Technical & Sports', 'shortname' => 'applied-tech'],
                        ],
                    ],
                ],
                'courses' => [
                    [
                        'suffix' => 'G10-CMATH',
                        'fullname' => 'Grade 10 — Core Mathematics (STEM)',
                        'summary' => 'CBE Senior School compulsory Core Mathematics for STEM learners (algebra, trigonometry, vectors, calculus readiness, and holiday homework packs).',
                        'dept' => 'g10-stem',
                    ],
                    [
                        'suffix' => 'G10-EMATH',
                        'fullname' => 'Grade 10 — Essential Mathematics',
                        'summary' => 'CBE Senior School compulsory Essential Mathematics for Social Sciences and Arts & Sports Science pathways.',
                        'dept' => 'senior-school',
                    ],
                    [
                        'suffix' => 'G10-ENG',
                        'fullname' => 'Grade 10 — English',
                        'summary' => 'CBE Senior School compulsory English language, comprehension, grammar, functional writing, and holiday practice.',
                        'dept' => 'languages',
                    ],
                    [
                        'suffix' => 'G10-KIS',
                        'fullname' => 'Grade 10 — Kiswahili',
                        'summary' => 'CBE Senior School compulsory Kiswahili (lugha, fasihi, insha, na mazoezi ya likizo).',
                        'dept' => 'languages',
                    ],
                    [
                        'suffix' => 'G10-CSL',
                        'fullname' => 'Grade 10 — Community Service Learning (CSL)',
                        'summary' => 'CBE Senior School compulsory Community Service Learning projects, reflection journals, and portfolio assessments.',
                        'dept' => 'senior-school',
                    ],
                    [
                        'suffix' => 'G10-BIO',
                        'fullname' => 'Grade 10 — Biology (STEM)',
                        'summary' => 'STEM Pure Sciences elective: cell biology, physiology, ecology, practical labs, and holiday assignments.',
                        'dept' => 'g10-stem',
                    ],
                    [
                        'suffix' => 'G10-CHEM',
                        'fullname' => 'Grade 10 — Chemistry (STEM)',
                        'summary' => 'STEM Pure Sciences elective: atomic structure, chemical bonding, stoichiometry, practicals, and revision packs.',
                        'dept' => 'g10-stem',
                    ],
                    [
                        'suffix' => 'G10-PHY',
                        'fullname' => 'Grade 10 — Physics (STEM)',
                        'summary' => 'STEM Pure Sciences elective: mechanics, waves, electricity, laboratory experiments, and holiday homework.',
                        'dept' => 'g10-stem',
                    ],
                    [
                        'suffix' => 'G10-SOC',
                        'fullname' => 'Grade 10 — Business Studies, History & Geography (Social Sciences)',
                        'summary' => 'Social Sciences pathway hub for History & Citizenship, Geography, Business Studies, CRE/IRE, and Literature.',
                        'dept' => 'g10-social',
                    ],
                    [
                        'suffix' => 'G10-ARTS',
                        'fullname' => 'Grade 10 — Arts & Sports Science',
                        'summary' => 'Arts & Sports Science pathway hub for Fine Art, Music, Theatre & Film, and Sports Science portfolios.',
                        'dept' => 'g10-arts',
                    ],
                    [
                        'suffix' => 'F3-MATH',
                        'fullname' => 'Form 3 — Mathematics (8-4-4)',
                        'summary' => 'Form 3 8-4-4 Mathematics term notes, holiday homework packs, worked PDF submissions, and topic quizzes.',
                        'dept' => 'form-3',
                    ],
                    [
                        'suffix' => 'F3-ENG',
                        'fullname' => 'Form 3 — English & Literature (8-4-4)',
                        'summary' => 'Form 3 8-4-4 English set books, essays, comprehension exercises, and holiday assignments.',
                        'dept' => 'form-3',
                    ],
                    [
                        'suffix' => 'F3-SCI',
                        'fullname' => 'Form 3 — Sciences Hub (Biology, Chemistry & Physics)',
                        'summary' => 'Form 3 8-4-4 practical notes, structured revision worksheets, and holiday homework packs.',
                        'dept' => 'form-3',
                    ],
                    [
                        'suffix' => 'F4-KCSE',
                        'fullname' => 'Form 4 — KCSE Revision & Holiday Homework Hub',
                        'summary' => 'Form 4 candidate class KCSE past papers, marking schemes, timed quizzes, and teacher-graded mock packs.',
                        'dept' => 'form-4',
                    ],
                ],
                'sections' => [
                    1 => ['name' => 'Term Notes & Curriculum Designs', 'summary' => 'Upload weekly lesson notes, KICD strand summaries, and reference PDFs here.'],
                    2 => ['name' => 'Holiday Homework Pack', 'summary' => 'Holiday revision packs where students upload PDF or phone-photo worked solutions for teacher marking.'],
                    3 => ['name' => 'CATs & Revision Quizzes', 'summary' => 'Add auto-marked Moodle Quizzes and Continuous Assessment Tests here.'],
                    4 => ['name' => 'Past Papers & Marking Schemes', 'summary' => 'KNEC / KCSE / school past papers and model answers for revision.'],
                ],
            ],
            'tpl-primary' => [
                'name' => 'YERH Primary & Junior School Blueprint',
                'shortname' => 'tpl-primary',
                'code' => 'tpl-primary',
                'city' => 'Nairobi',
                'country' => 'KE',
                'departments' => [
                    [
                        'name' => 'Pre-Primary (ECDE)',
                        'shortname' => 'ecde',
                        'children' => [
                            ['name' => 'PP1', 'shortname' => 'pp1'],
                            ['name' => 'PP2', 'shortname' => 'pp2'],
                        ],
                    ],
                    [
                        'name' => 'Lower Primary (Grades 1-3)',
                        'shortname' => 'lower-primary',
                        'children' => [
                            ['name' => 'Grade 1', 'shortname' => 'grade-1'],
                            ['name' => 'Grade 2', 'shortname' => 'grade-2'],
                            ['name' => 'Grade 3', 'shortname' => 'grade-3'],
                        ],
                    ],
                    [
                        'name' => 'Upper Primary (Grades 4-6 - KPSEA)',
                        'shortname' => 'upper-primary',
                        'children' => [
                            ['name' => 'Grade 4', 'shortname' => 'grade-4'],
                            ['name' => 'Grade 5', 'shortname' => 'grade-5'],
                            ['name' => 'Grade 6 (KPSEA)', 'shortname' => 'grade-6'],
                        ],
                    ],
                    [
                        'name' => 'Junior School (Grades 7-9 - KJSEA)',
                        'shortname' => 'junior-school',
                        'children' => [
                            ['name' => 'Grade 7', 'shortname' => 'grade-7'],
                            ['name' => 'Grade 8', 'shortname' => 'grade-8'],
                            ['name' => 'Grade 9 (KJSEA)', 'shortname' => 'grade-9'],
                        ],
                    ],
                ],
                'courses' => [
                    [
                        'suffix' => 'LP-CORE',
                        'fullname' => 'Lower Primary (Grades 1-3) — Literacy, Numeracy & Environmental Pack',
                        'summary' => 'KICD Lower Primary learning areas: English & Kiswahili Language Activities, Mathematical Activities, Environmental Activities, CRE/IRE, and Movement & Creative Activities.',
                        'dept' => 'lower-primary',
                    ],
                    [
                        'suffix' => 'UP-MATH',
                        'fullname' => 'Upper Primary (Grades 4-6) — Mathematics',
                        'summary' => 'CBE Upper Primary Mathematics strands, weekly practice sheets, KPSEA readiness quizzes, and holiday homework.',
                        'dept' => 'upper-primary',
                    ],
                    [
                        'suffix' => 'UP-ENG',
                        'fullname' => 'Upper Primary (Grades 4-6) — English',
                        'summary' => 'CBE Upper Primary English reading comprehension, grammar, composition writing, and holiday homework.',
                        'dept' => 'upper-primary',
                    ],
                    [
                        'suffix' => 'UP-KIS',
                        'fullname' => 'Upper Primary (Grades 4-6) — Kiswahili',
                        'summary' => 'CBE Upper Primary Kiswahili (kusoma, kuandika, sarufi, insha na kazi ya likizo).',
                        'dept' => 'upper-primary',
                    ],
                    [
                        'suffix' => 'UP-SCI',
                        'fullname' => 'Upper Primary (Grades 4-6) — Science & Technology',
                        'summary' => 'CBE Upper Primary Science & Technology inquiry activities, diagrams, and formative assessments.',
                        'dept' => 'upper-primary',
                    ],
                    [
                        'suffix' => 'UP-SOC',
                        'fullname' => 'Upper Primary (Grades 4-6) — Agriculture, Nutrition, Social Studies & Creative Arts',
                        'summary' => 'CBE Upper Primary Agriculture & Nutrition, Social Studies, CRE/IRE, and Creative Arts projects.',
                        'dept' => 'upper-primary',
                    ],
                    [
                        'suffix' => 'JSS-MATH',
                        'fullname' => 'Junior School (Grades 7-9) — Mathematics',
                        'summary' => 'KICD Junior School Mathematics (numbers, algebra, geometry, data handling, KJSEA practice & holiday packs).',
                        'dept' => 'junior-school',
                    ],
                    [
                        'suffix' => 'JSS-ENG',
                        'fullname' => 'Junior School (Grades 7-9) — English',
                        'summary' => 'KICD Junior School English language, literature, functional writing, and KJSEA assessments.',
                        'dept' => 'junior-school',
                    ],
                    [
                        'suffix' => 'JSS-KIS',
                        'fullname' => 'Junior School (Grades 7-9) — Kiswahili',
                        'summary' => 'KICD Junior School Kiswahili (ufahamu, sarufi, fasihi simulizi, insha na kazi ya likizo).',
                        'dept' => 'junior-school',
                    ],
                    [
                        'suffix' => 'JSS-SCI',
                        'fullname' => 'Junior School (Grades 7-9) — Integrated Science',
                        'summary' => 'KICD Junior School Integrated Science (biology, chemistry, physics foundations, practical labs & quizzes).',
                        'dept' => 'junior-school',
                    ],
                    [
                        'suffix' => 'JSS-TECH',
                        'fullname' => 'Junior School (Grades 7-9) — Pre-Technical & Business Studies',
                        'summary' => 'KICD Junior School Pre-Technical Studies, Computer Science / Digital Literacy, and Business Studies projects.',
                        'dept' => 'junior-school',
                    ],
                    [
                        'suffix' => 'JSS-HUM',
                        'fullname' => 'Junior School (Grades 7-9) — Social Studies, CRE/IRE, Agriculture & Creative Arts',
                        'summary' => 'KICD Junior School Social Studies, Religious Education, Agriculture & Nutrition, and Creative Arts & Sports.',
                        'dept' => 'junior-school',
                    ],
                ],
                'sections' => [
                    1 => ['name' => 'Strand Notes & Learning Activities', 'summary' => 'Upload KICD strand notes, worksheets, and parent-guided reading packs here.'],
                    2 => ['name' => 'Holiday Homework Pack', 'summary' => 'Holiday homework assignments where learners/parents upload a photo or PDF of completed work.'],
                    3 => ['name' => 'Formative Assessments & Quizzes', 'summary' => 'Continuous Assessment Tests (CATs), KPSEA / KJSEA practice quizzes, and projects.'],
                ],
            ],
        ];
    }

    /**
     * Ensure both Kenyan Master Blueprint companies, their class/department hierarchies,
     * and starter subjects (with sections + sample Holiday Homework Assignment) exist.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function seed_blueprints(): array
    {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/assign/lib.php');

        if (empty($USER->id) || ! is_siteadmin($USER->id)) {
            $admin = get_admin();
            if ($admin) {
                \core\session\manager::set_user($admin);
            }
        }

        $assignModule = $DB->get_record('modules', ['name' => 'assign'], '*', MUST_EXIST);
        $report = [];

        foreach (self::definitions() as $key => $spec) {
            $companyRec = $DB->get_record('local_iomad_companies', ['shortname' => $spec['shortname']]);
            if (! $companyRec) {
                $createData = (object) [
                    'name' => $spec['name'],
                    'shortname' => $spec['shortname'],
                    'code' => $spec['code'],
                    'address' => 'YERH Master Blueprint Template (Kenyan KICD/CBE)',
                    'city' => $spec['city'],
                    'region' => 'Nairobi',
                    'postcode' => '00100',
                    'country' => $spec['country'],
                    'hostname' => '',
                    'theme' => 'iomadboost',
                    'maincolor' => '#192c57',
                    'headingcolor' => '#192c57',
                    'linkcolor' => '#192c57',
                    'suspendafter' => 0,
                    'suspended' => 0,
                ];
                $companyObj = company::create_company($createData);
                $companyRec = $DB->get_record('local_iomad_companies', ['id' => $companyObj->id], '*', MUST_EXIST);
            } else {
                $companyObj = new company((int) $companyRec->id);
            }

            $companyId = (int) $companyRec->id;
            $rootDept = company::get_company_parentnode($companyId);
            $deptMap = ['root' => (int) $rootDept->id];

            $deptsCreated = 0;
            foreach ($spec['departments'] as $group) {
                $groupId = self::ensure_department($companyId, $group['name'], $group['shortname'], (int) $rootDept->id, $deptsCreated);
                $deptMap[$group['shortname']] = $groupId;
                foreach ($group['children'] ?? [] as $child) {
                    $childId = self::ensure_department($companyId, $child['name'], $child['shortname'], $groupId, $deptsCreated);
                    $deptMap[$child['shortname']] = $childId;
                }
            }

            $prefix = strtoupper(str_replace('tpl-', 'TPL-', $spec['shortname']));
            $prefix = $spec['shortname'] === 'tpl-secondary' ? 'TPL-SEC' : 'TPL-PRI';
            $categoryId = ! empty($companyRec->coursecategoryid) ? (int) $companyRec->coursecategoryid : (int) $CFG->defaultrequestcategory;
            $courseDefaults = get_config('moodlecourse');
            $coursesCreated = 0;

            foreach ($spec['courses'] as $cSpec) {
                $shortname = $prefix . '-' . $cSpec['suffix'];
                $existingCourse = $DB->get_record('course', ['shortname' => $shortname]);
                $deptId = $deptMap[$cSpec['dept']] ?? (int) $rootDept->id;

                if (! $existingCourse) {
                    $courseData = (object) array_merge((array) $courseDefaults, [
                        'fullname' => $cSpec['fullname'],
                        'shortname' => $shortname,
                        'category' => $categoryId,
                        'summary' => '<p>' . s($cSpec['summary']) . '</p>',
                        'summaryformat' => FORMAT_HTML,
                        'format' => 'topics',
                        'numsections' => count($spec['sections']),
                        'visible' => 1,
                        'selfenrol' => 1,
                        'startdate' => usergetmidnight(time()),
                        'restrictmodules' => 0,
                    ]);
                    $course = company::create_course($courseData, $companyObj);
                    $coursesCreated++;

                    // Map course into its matching class/department inside the template company.
                    $DB->set_field(
                        'local_iomad_company_courses',
                        'departmentid',
                        $deptId,
                        ['companyid' => $companyId, 'courseid' => (int) $course->id]
                    );

                    // Populate structured Kenyan term & holiday sections.
                    course_create_sections_if_missing($course, array_keys($spec['sections']));
                    foreach ($spec['sections'] as $secNum => $secInfo) {
                        $secRec = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $secNum]);
                        if ($secRec) {
                            course_update_section($course, $secRec, [
                                'name' => $secInfo['name'],
                                'summary' => '<p>' . s($secInfo['summary']) . '</p>',
                                'summaryformat' => FORMAT_HTML,
                            ]);
                        }
                    }

                    // Add a ready-to-use Holiday Homework Assignment (File upload enabled) in Section 2.
                    self::add_starter_holiday_assignment($course, (int) $assignModule->id, 2);
                } else {
                    // Ensure course is linked to the blueprint company and department.
                    if (! $DB->record_exists('local_iomad_company_courses', ['companyid' => $companyId, 'courseid' => (int) $existingCourse->id])) {
                        $companyObj->add_course($existingCourse, $deptId, true);
                    }
                }
            }

            $report[$key] = [
                'company_id' => $companyId,
                'name' => $spec['name'],
                'shortname' => $spec['shortname'],
                'departments_created' => $deptsCreated,
                'departments_total' => $DB->count_records('local_iomad_company_departments', ['companyid' => $companyId]) - 1,
                'courses_created' => $coursesCreated,
                'courses_total' => $DB->count_records('local_iomad_company_courses', ['companyid' => $companyId]),
            ];
        }

        return $report;
    }

    /**
     * Duplicate departments and/or starter courses from a blueprint/source company into a target school.
     * Idempotent: existing departments and already-cloned courses are safely skipped.
     *
     * @param list<int> $selectedCourseIds Empty means clone all courses from the source company.
     * @return array<string, mixed>
     */
    public static function clone_blueprint(
        int $sourceCompanyId,
        int $targetCompanyId,
        bool $cloneDepartments = true,
        bool $cloneCourses = true,
        array $selectedCourseIds = []
    ): array {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/externallib.php');

        if ($sourceCompanyId <= 0 || $targetCompanyId <= 0 || $sourceCompanyId === $targetCompanyId) {
            throw new \invalid_parameter_exception('Choose two different schools (source blueprint and target school).');
        }

        $sourceRec = $DB->get_record('local_iomad_companies', ['id' => $sourceCompanyId], '*', MUST_EXIST);
        $targetRec = $DB->get_record('local_iomad_companies', ['id' => $targetCompanyId], '*', MUST_EXIST);
        $targetCompany = new company($targetCompanyId);

        $sourceRoot = company::get_company_parentnode($sourceCompanyId);
        $targetRoot = company::get_company_parentnode($targetCompanyId);

        $deptIdMap = [(int) $sourceRoot->id => (int) $targetRoot->id];
        $departmentsCreated = [];
        $departmentsSkipped = [];

        // Map/clone full department tree breadth-first from root.
        $allSourceDepts = $DB->get_records('local_iomad_company_departments', ['companyid' => $sourceCompanyId], 'id ASC');
        $byParent = [];
        foreach ($allSourceDepts as $d) {
            if ((int) $d->parentid === 0) {
                continue;
            }
            $byParent[(int) $d->parentid][] = $d;
        }

        $queue = [(int) $sourceRoot->id];
        while ($queue !== []) {
            $parentSrcId = array_shift($queue);
            $parentDstId = $deptIdMap[$parentSrcId] ?? (int) $targetRoot->id;
            foreach ($byParent[$parentSrcId] ?? [] as $srcDept) {
                $existing = self::find_target_department($targetCompanyId, (string) $srcDept->name, (string) $srcDept->shortname, $parentDstId);
                if ($existing) {
                    $deptIdMap[(int) $srcDept->id] = (int) $existing->id;
                    $departmentsSkipped[] = (string) $srcDept->name;
                } elseif ($cloneDepartments) {
                    $newDeptId = (int) company::create_department(
                        null,
                        $targetCompanyId,
                        (string) $srcDept->name,
                        (string) $srcDept->shortname,
                        $parentDstId,
                        true
                    );
                    $deptIdMap[(int) $srcDept->id] = $newDeptId;
                    $departmentsCreated[] = (string) $srcDept->name;
                } else {
                    $deptIdMap[(int) $srcDept->id] = $parentDstId;
                }
                $queue[] = (int) $srcDept->id;
            }
        }

        $coursesCreated = [];
        $coursesSkipped = [];
        $coursesFailed = [];

        if ($cloneCourses) {
            $sourceLinks = $DB->get_records('local_iomad_company_courses', ['companyid' => $sourceCompanyId], 'id ASC');
            $targetCategoryId = ! empty($targetRec->coursecategoryid)
                ? (int) $targetRec->coursecategoryid
                : (int) $CFG->defaultrequestcategory;
            $schoolPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string) ($targetRec->shortname ?: $targetRec->code ?: 'SCH')) ?? 'SCH');
            if ($schoolPrefix === '') {
                $schoolPrefix = 'SCH' . $targetCompanyId;
            }
            $selectedLookup = $selectedCourseIds !== [] ? array_flip(array_map('intval', $selectedCourseIds)) : null;

            $dupOptions = [
                ['name' => 'activities', 'value' => 1],
                ['name' => 'blocks', 'value' => 0],
                ['name' => 'filters', 'value' => 0],
                ['name' => 'users', 'value' => 0],
                ['name' => 'enrolments', 'value' => 0],
                ['name' => 'role_assignments', 'value' => 0],
                ['name' => 'comments', 'value' => 0],
                ['name' => 'userscompletion', 'value' => 0],
                ['name' => 'logs', 'value' => 0],
                ['name' => 'grade_histories', 'value' => 0],
            ];

            foreach ($sourceLinks as $link) {
                $srcCourseId = (int) $link->courseid;
                if ($selectedLookup !== null && ! isset($selectedLookup[$srcCourseId])) {
                    continue;
                }
                $srcCourse = $DB->get_record('course', ['id' => $srcCourseId]);
                if (! $srcCourse) {
                    continue;
                }

                // Derive clean per-school shortname (e.g. TPL-SEC-G10-CMATH -> NSS-G10-CMATH).
                $suffix = preg_replace('/^TPL-(?:SEC|PRI)-/i', '', (string) $srcCourse->shortname) ?? (string) $srcCourse->shortname;
                $targetShortname = substr($schoolPrefix . '-' . $suffix, 0, 95);

                if ($DB->record_exists('course', ['shortname' => $targetShortname])) {
                    $coursesSkipped[] = (string) $srcCourse->fullname . ' (' . $targetShortname . ')';
                    continue;
                }

                $mappedDeptId = $deptIdMap[(int) $link->departmentid] ?? (int) $targetRoot->id;

                try {
                    $duplicated = core_course_external::duplicate_course(
                        $srcCourseId,
                        (string) $srcCourse->fullname,
                        $targetShortname,
                        $targetCategoryId,
                        1,
                        $dupOptions
                    );
                    $newCourseId = (int) ($duplicated['id'] ?? 0);
                    if ($newCourseId > 0) {
                        $newCourse = $DB->get_record('course', ['id' => $newCourseId], '*', MUST_EXIST);
                        // Ensure manual enrolment is enabled and self-enrolment disabled (manager-enrolled school model).
                        foreach ($DB->get_records('enrol', ['courseid' => $newCourseId]) as $enrolInstance) {
                            $desiredStatus = ($enrolInstance->enrol === 'manual') ? 0 : 1;
                            if ((int) $enrolInstance->status !== $desiredStatus) {
                                $DB->set_field('enrol', 'status', $desiredStatus, ['id' => $enrolInstance->id]);
                            }
                        }
                        $targetCompany->add_course($newCourse, $mappedDeptId, true);
                        $coursesCreated[] = [
                            'id' => $newCourseId,
                            'fullname' => (string) $newCourse->fullname,
                            'shortname' => $targetShortname,
                        ];
                    }
                } catch (\Throwable $e) {
                    $coursesFailed[] = (string) $srcCourse->fullname . ': ' . $e->getMessage();
                }
            }
        }

        return [
            'source_name' => (string) $sourceRec->name,
            'target_name' => (string) $targetRec->name,
            'target_company_id' => $targetCompanyId,
            'departments_created' => $departmentsCreated,
            'departments_skipped' => $departmentsSkipped,
            'courses_created' => $coursesCreated,
            'courses_skipped' => $coursesSkipped,
            'courses_failed' => $coursesFailed,
        ];
    }

    private static function ensure_department(int $companyId, string $name, string $shortname, int $parentId, int &$createdCount): int
    {
        $existing = self::find_target_department($companyId, $name, $shortname, $parentId);
        if ($existing) {
            return (int) $existing->id;
        }
        $createdCount++;
        return (int) company::create_department(null, $companyId, $name, $shortname, $parentId, true);
    }

    private static function find_target_department(int $companyId, string $name, string $shortname, int $parentId): ?\stdClass
    {
        global $DB;

        $byParentAndShort = $DB->get_record_sql(
            "SELECT * FROM {local_iomad_company_departments}
             WHERE companyid = :cid AND (LOWER(shortname) = :s OR LOWER(name) = :n)
             ORDER BY CASE WHEN parentid = :pid THEN 0 ELSE 1 END, id ASC",
            [
                'cid' => $companyId,
                's' => strtolower(trim($shortname)),
                'n' => strtolower(trim($name)),
                'pid' => $parentId,
            ],
            IGNORE_MULTIPLE
        );

        return $byParentAndShort ?: null;
    }

    private static function add_starter_holiday_assignment(\stdClass $course, int $assignModuleId, int $sectionNum): void
    {
        global $DB;

        $already = $DB->record_exists('assign', ['course' => $course->id]);
        if ($already) {
            return;
        }

        $now = time();
        $moduleinfo = new \stdClass();
        $moduleinfo->modulename = 'assign';
        $moduleinfo->module = $assignModuleId;
        $moduleinfo->course = $course->id;
        $moduleinfo->section = $sectionNum;
        $moduleinfo->visible = 1;
        $moduleinfo->visibleoncoursepage = 1;
        $moduleinfo->cmidnumber = '';
        $moduleinfo->groupmode = 0;
        $moduleinfo->groupingid = 0;
        $moduleinfo->name = 'Holiday Homework Pack — Upload Worked Solutions (PDF / Photo)';
        $moduleinfo->intro = '<p>Download the holiday revision questions attached by your teacher, complete all workings neatly in your exercise book, and upload a clear PDF or phone photos of your solutions here for marking.</p>';
        $moduleinfo->introformat = FORMAT_HTML;
        $moduleinfo->alwaysshowdescription = 1;
        $moduleinfo->submissiondrafts = 0;
        $moduleinfo->requiresubmissionstatement = 0;
        $moduleinfo->sendnotifications = 0;
        $moduleinfo->sendlatenotifications = 0;
        $moduleinfo->sendstudentnotifications = 1;
        $moduleinfo->duedate = $now + (30 * DAYSECS);
        $moduleinfo->allowsubmissionsfromdate = $now;
        $moduleinfo->cutoffdate = 0;
        $moduleinfo->gradingduedate = $now + (37 * DAYSECS);
        $moduleinfo->grade = 100;
        $moduleinfo->teamsubmission = 0;
        $moduleinfo->requireallteammemberssubmit = 0;
        $moduleinfo->blindmarking = 0;
        $moduleinfo->markingworkflow = 0;
        $moduleinfo->markingallocation = 0;
        $moduleinfo->maxattempts = -1;
        $moduleinfo->attemptreopenmethod = 'none';
        $moduleinfo->assignsubmission_file_enabled = 1;
        $moduleinfo->assignsubmission_file_maxfiles = 5;
        $moduleinfo->assignsubmission_file_maxsizebytes = 0;
        $moduleinfo->assignsubmission_onlinetext_enabled = 1;
        $moduleinfo->assignfeedback_comments_enabled = 1;
        $moduleinfo->assignfeedback_editpdf_enabled = 1;
        $moduleinfo->completion = 0;

        try {
            add_moduleinfo($moduleinfo, $course);
        } catch (\Throwable $e) {
            // Non-fatal: course & sections still exist cleanly even if assign plugin config differs.
            error_log('YERH blueprint starter assignment skipped for course ' . $course->id . ': ' . $e->getMessage());
        }
    }
}
