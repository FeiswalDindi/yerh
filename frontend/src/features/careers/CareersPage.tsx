import {
  ArrowRight,
  Award,
  Briefcase,
  Building2,
  CheckCircle2,
  Handshake,
  LineChart,
  TrendingUp,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { PageIntro } from '../../shared/PageIntro';
import { usePageTitle } from '../../shared/usePageTitle';
import { CareerCmsSections } from './CareerRoleShared';
import './careers.css';

const CAREER_PATHWAYS = [
  {
    id: 'institutions',
    href: '/careers/institutions',
    badge: 'Schools · Universities · Hubs',
    title: 'Register Institution',
    summary:
      'Equip learners and incubated founders with verified access, venture pathways, cohort analytics, and Moodle integration.',
    highlights: [
      'Automatic domain verification or coordinator approval',
      'High school teaching guides, marks & certificates',
      'Dedicated institutional portal & administrator oversight',
    ],
    cta: 'Open Register Institution',
    icon: Building2,
  },
  {
    id: 'mentorships',
    href: '/careers/mentorships',
    badge: 'Founders & Industry Practitioners',
    title: 'Mentorships',
    summary:
      'Coach emerging entrepreneurs across structured incubation stages, share feedback in Moodle, and grow sector capacity.',
    highlights: [
      'Multi-institution venture coaching dashboard',
      'Grade stage milestones & guide product readiness',
      'Propose paid Moodle courses and earn royalties',
    ],
    cta: 'Open Mentorships',
    icon: Award,
  },
  {
    id: 'partnerships',
    href: '/careers/partnerships',
    badge: 'Organisations & Ecosystem Partners',
    title: 'Partnerships',
    summary:
      'Co-host entrepreneurship clinics and bootcamps, propose training themes, and connect with youth ventures nationwide.',
    highlights: [
      'Partner Dashboard to organize & submit events',
      'Track registrations and manage speakers/hosts',
      'Homepage & event catalogue organizational visibility',
    ],
    cta: 'Open Partnerships',
    icon: Handshake,
  },
  {
    id: 'invest',
    href: '/careers/invest',
    badge: 'Capital · Grants · Angels',
    title: 'Invest',
    summary:
      'Back incubation-ready youth enterprises that have proven execution, compliance readiness, and customer traction.',
    highlights: [
      'Structured diligence across vetted youth ventures',
      'Launch targeted funding challenges or fellowships',
      'Transparent milestone tracking overseen by YERH',
    ],
    cta: 'Open Invest',
    icon: LineChart,
  },
];

export function CareersPage() {
  usePageTitle('Careers & Collaboration', {
    description:
      'Explore dedicated standalone pathways on YERH for Register Institution, Mentorships, Partnerships, and Invest.',
    canonicalPath: '/careers',
  });

  return (
    <>
      <PageIntro
        eyebrow="Careers & Collaboration"
        title="Build the future of youth enterprise with us."
        description="Choose a dedicated pathway below to review role perks, understand the onboarding process, and submit your application directly to YERH administrators."
      />
      <section className="container section">
        <div className="careers-pillars-grid">
          {CAREER_PATHWAYS.map((pillar) => {
            const Icon = pillar.icon;
            return (
              <article className="profile-panel careers-pillar-card" key={pillar.id}>
                <div className="careers-pillar-top">
                  <span className="careers-pillar-icon" aria-hidden="true">
                    <Icon size={22} />
                  </span>
                  <span className="users-badge">{pillar.badge}</span>
                </div>
                <h2>{pillar.title}</h2>
                <p>{pillar.summary}</p>
                <ul className="careers-checklist">
                  {pillar.highlights.map((item) => (
                    <li key={item}>
                      <CheckCircle2 size={15} aria-hidden="true" /> {item}
                    </li>
                  ))}
                </ul>
                <Link className="button" to={pillar.href}>
                  {pillar.cta} <ArrowRight size={16} />
                </Link>
              </article>
            );
          })}
        </div>

        <CareerCmsSections
          pathname="/careers"
          eyebrow="HOW COLLABORATION WORKS"
          heading="Transparent roles, real ecosystem impact"
        />

        <div className="profile-panel careers-overview-banner">
          <div>
            <p className="eyebrow">
              <Briefcase size={14} style={{ display: 'inline', verticalAlign: 'middle' }} /> DIRECT
              ADMIN REVIEW
            </p>
            <h2>Every request goes directly to YERH Administrators</h2>
            <p>
              All institutional onboardings, mentorship applications, partnership proposals, and
              investment inquiries are reviewed inside the Admin Approval Queue so nothing gets
              lost.
            </p>
          </div>
          <Link className="button button-gold" to="/careers/partnerships">
            <TrendingUp size={16} aria-hidden="true" /> Explore Partnerships
          </Link>
        </div>
      </section>
    </>
  );
}
