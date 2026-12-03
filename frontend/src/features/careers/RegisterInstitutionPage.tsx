import {
  Award,
  Building2,
  CheckCircle2,
  GraduationCap,
  School,
  ShieldCheck,
  Sparkles,
  Users,
} from 'lucide-react';
import { PageIntro } from '../../shared/PageIntro';
import { usePageTitle } from '../../shared/usePageTitle';
import { InstitutionOnboardingForm } from '../institutions/InstitutionOnboardingPage';
import { ApplicationProcessSection, CareerCmsSections, RolePerksSection } from './CareerRoleShared';
import './careers.css';

const INSTITUTION_PERKS = [
  {
    icon: <ShieldCheck size={20} />,
    title: 'Verified Domain Auto-Approval',
    description:
      'Students signing in with official institutional email domains are affiliated automatically without manual bottlenecks.',
  },
  {
    icon: <Building2 size={20} />,
    title: 'Dedicated Institutional Portal',
    description:
      'Focal coordinators track student ventures, incubation stages, attendance, and milestone progress from one workspace.',
  },
  {
    icon: <GraduationCap size={20} />,
    title: 'Synced Moodle Classrooms',
    description:
      'Access YERH LMS coursework, Moodle Teaching & Grading Guides, and verified certificates tailored to your cohorts.',
  },
  {
    icon: <Users size={20} />,
    title: 'External Mentor Matching',
    description:
      'Connect campus and hub founders with vetted YERH industry mentors who evaluate stages and guide market readiness.',
  },
  {
    icon: <Award size={20} />,
    title: 'Recognized Student Credentials',
    description:
      'Issue verifiable YERH achievement and completion certificates for high school cohorts and university founders.',
  },
  {
    icon: <Sparkles size={20} />,
    title: 'National Shop Visibility',
    description:
      'Approved university and hub ventures can showcase real products on the YERH Shop and apply to national opportunities.',
  },
];

const INSTITUTION_PROCESS = [
  {
    title: 'Submit Institution Profile',
    description:
      'Complete the form below with your institution type, focal coordinator details, optional email domains, and MOU PDF.',
  },
  {
    title: 'Admin Review & Verification',
    description:
      'YERH administrators verify your institution details and agreement inside the Approval Queue.',
  },
  {
    title: 'Portal & Domain Activation',
    description:
      'Your institution goes live in the platform sign-in selector and your focal coordinator receives portal access.',
  },
  {
    title: 'Launch Student Cohorts',
    description:
      'Invite or auto-approve students, organize venture teams, track milestones, and request verified certificates.',
  },
];

export function RegisterInstitutionPage() {
  usePageTitle('Register Institution', {
    description:
      'Onboard your high school, university, or innovation hub on YERH for Moodle classrooms, verified student affiliation, cohort analytics, and certificates.',
    keywords:
      'register institution YERH, university entrepreneurship portal, high school hub Kenya',
    canonicalPath: '/careers/institutions',
  });

  return (
    <>
      <PageIntro
        eyebrow="Register Institution"
        title="Onboard your high school, university, or innovation hub."
        description="Bring structured entrepreneurship learning, verified student affiliation, cohort tracking, and Moodle classroom integration to your campus or hub."
      />
      <section className="container section">
        <div className="careers-institution-types" aria-label="Supported institution types">
          <article className="profile-panel careers-type-card">
            <School size={24} aria-hidden="true" />
            <h2>Primary &amp; High Schools</h2>
            <p>
              Dedicated IOMAD school subdomain for digital holiday homework, teacher marking,
              department management, and simple Admission No. + Parent Phone student login.
            </p>
          </article>
          <article className="profile-panel careers-type-card">
            <GraduationCap size={24} aria-hidden="true" />
            <h2>Universities &amp; Colleges</h2>
            <p>
              Auto-approved student sign-in via verified campus email domains, coordinator
              approvals, and campus entrepreneurship portals.
            </p>
          </article>
          <article className="profile-panel careers-type-card">
            <Sparkles size={24} aria-hidden="true" />
            <h2>Innovation Hubs</h2>
            <p>
              Co-manage founder cohorts, link external YERH mentors, track venture product listings,
              and review progression evidence.
            </p>
          </article>
        </div>

        <RolePerksSection
          eyebrow="INSTITUTION PERKS"
          heading="What your institution unlocks on YERH"
          perks={INSTITUTION_PERKS}
        />

        <ApplicationProcessSection
          eyebrow="ONBOARDING PROCESS"
          heading="Four steps from application to active cohorts"
          steps={INSTITUTION_PROCESS}
        />

        <CareerCmsSections
          pathname="/careers/institutions"
          eyebrow="TAILORED WORKFLOWS"
          heading="Built for schools, universities, and hubs"
        />

        <div className="contact-grid careers-application-split" id="application-form">
          <div className="profile-panel careers-side-note">
            <p className="eyebrow">DEDICATED APPLICATION</p>
            <h2>Ready to register your institution?</h2>
            <p>
              Submit your institution details and optional MOU or authorization letter. Once an
              administrator approves your application, your institution appears in sign-in and
              affiliation workflows automatically, and your focal coordinator unlocks the portal.
            </p>
            <ul className="careers-checklist">
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Fast activation in institutional
                selectors
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Verified email domain auto-approval
                support
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Dedicated high school, university, or
                hub workflows
              </li>
            </ul>
          </div>

          <InstitutionOnboardingForm />
        </div>
      </section>
    </>
  );
}
