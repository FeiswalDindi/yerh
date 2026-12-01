import {
  Award,
  BookOpen,
  CheckCircle2,
  Compass,
  Layers,
  MessageSquare,
  Trophy,
} from 'lucide-react';
import { PageIntro } from '../../shared/PageIntro';
import { usePageTitle } from '../../shared/usePageTitle';
import {
  ApplicationProcessSection,
  CareerApplicationForm,
  CareerCmsSections,
  RolePerksSection,
} from './CareerRoleShared';
import './careers.css';

const MENTOR_PERKS = [
  {
    icon: <Layers size={20} />,
    title: 'Multi-Institution Coaching Hub',
    description:
      'Guide assigned ventures across universities and innovation hubs from one unified Mentor Dashboard and single Moodle login.',
  },
  {
    icon: <Compass size={20} />,
    title: 'Structured Incubation Grading',
    description:
      'Guide assigned student ventures through institutional cohorts inside Moodle with clear milestones, feedback, and graduation tracking.',
  },
  {
    icon: <BookOpen size={20} />,
    title: 'Author Courses & Earn Royalties',
    description:
      'Propose specialized standalone courses for the YERH LMS and earn transparent royalties on confirmed learner enrolments.',
  },
  {
    icon: <MessageSquare size={20} />,
    title: 'Verified Mentor Voice',
    description:
      'Stand out with a recognized Mentor profile across YERH public forums, articles, and founder discussion circles.',
  },
  {
    icon: <Trophy size={20} />,
    title: 'Leaderboard & Impact Tracking',
    description:
      'Track active and graduated ventures you have guided while building public recognition on the YERH Leaderboard.',
  },
  {
    icon: <Award size={20} />,
    title: 'Flexible Remote or Campus Coaching',
    description:
      'Schedule reviews around your professional calendar while making measurable impact on emerging Kenyan founders.',
  },
];

const MENTOR_PROCESS = [
  {
    title: 'Submit Mentor Application',
    description:
      'Share your industry background, areas of expertise, LinkedIn profile, and coaching availability in the form below.',
  },
  {
    title: 'YERH Admin Review',
    description:
      'Platform administrators review your experience and alignment with active founder sectors in the Approval Queue.',
  },
  {
    title: 'Mentor Access & Moodle Sync',
    description:
      'Once approved, signed-in verified accounts unlock immediately — or you receive a secure 14-day role invitation link by email to activate your Mentor workspace and Moodle educator access.',
  },
  {
    title: 'Coach Ventures & Propose Courses',
    description:
      'Receive venture assignments across institutional cohorts, guide founders inside Moodle, and optionally publish paid LMS courses with tracked royalties.',
  },
];

export function MentorshipsPage() {
  usePageTitle('Mentorships', {
    description:
      'Apply to become a YERH Mentor. Coach incubated Kenyan founders across institutions, grade milestones in Moodle, and earn royalties from authored courses.',
    keywords: 'YERH mentorships, become a mentor Kenya, startup mentorship YERH',
    canonicalPath: '/careers/mentorships',
  });

  return (
    <>
      <PageIntro
        eyebrow="Mentorships"
        title="Guide the next generation of Kenyan founders."
        description="Share your operational wisdom, coach incubated ventures through structured stages, and build measurable entrepreneurial capability."
      />
      <section className="container section">
        <RolePerksSection
          eyebrow="MENTOR PERKS & BENEFITS"
          heading="Why experienced builders mentor on YERH"
          perks={MENTOR_PERKS}
        />

        <ApplicationProcessSection
          eyebrow="APPLICATION PROCESS"
          heading="How to become a YERH Mentor"
          steps={MENTOR_PROCESS}
        />

        <CareerCmsSections
          pathname="/careers/mentorships"
          fallbackPath="/careers/mentorship"
          eyebrow="MENTORSHIP IMPACT"
          heading="Structured coaching across the YERH ecosystem"
        />

        <div className="contact-grid careers-application-split" id="application-form">
          <div className="profile-panel careers-side-note">
            <p className="eyebrow">MENTOR APPLICATION</p>
            <h2>Flexible, high-trust coaching.</h2>
            <p>
              Applications are reviewed directly by YERH platform administrators. If you apply while
              signed in to a verified YERH account, Admin can unlock your Mentor role immediately;
              otherwise, approved applicants receive a secure 14-day invitation link by email.
            </p>
            <ul className="careers-checklist">
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Single login for ventures across
                multiple institutions
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Dedicated Moodle cohort classrooms
                &amp; progress syncing
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Optional course authoring proposals
                with tracked royalties
              </li>
            </ul>
          </div>

          <CareerApplicationForm
            track="mentorship"
            heading="Apply to become a YERH Mentor"
            lead="Tell us about your entrepreneurial or industry background and where you can guide young founders."
            orgLabel="Company / venture affiliation (optional)"
            orgPlaceholder="e.g. Savanna Foods Ltd"
            focusLabel="Areas of expertise"
            focusPlaceholder="e.g. Agribusiness, Finance, Go-to-Market, SaaS"
            messagePlaceholder="Share your experience, ventures you have built or advised, and your availability..."
            submitLabel="Submit mentorship application"
          />
        </div>
      </section>
    </>
  );
}
