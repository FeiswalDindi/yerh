import {
  BookMarked,
  CalendarRange,
  CheckCircle2,
  Globe2,
  Handshake,
  Megaphone,
  Users2,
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

const PARTNER_PERKS = [
  {
    icon: <CalendarRange size={20} />,
    title: 'Dedicated Partner Events Workspace',
    description:
      'Create and submit virtual or physical clinics, workshops, and bootcamps directly through your Partner Dashboard.',
  },
  {
    icon: <Users2 size={20} />,
    title: 'Live Attendee Rosters & Insights',
    description:
      'Track verified event bookings in real time, manage host and facilitator lineups, and measure community turnout.',
  },
  {
    icon: <BookMarked size={20} />,
    title: 'Course Theme Proposals',
    description:
      'Propose industry-relevant training themes to YERH platform administrators for publication across the YERH LMS.',
  },
  {
    icon: <Megaphone size={20} />,
    title: 'Ecosystem & Homepage Visibility',
    description:
      'Showcase your brand across the YERH homepage partner strip, event catalogue, and institutional outreach channels.',
  },
  {
    icon: <Handshake size={20} />,
    title: 'Direct Access to Youth Ventures',
    description:
      'Collaborate with emerging founders across Kenyan universities, high schools, and innovation hubs.',
  },
  {
    icon: <Globe2 size={20} />,
    title: 'Co-Branded Impact Programmes',
    description:
      'Sponsor sector challenges, market-access clinics, or regional entrepreneurship drives with transparent oversight.',
  },
];

const PARTNER_PROCESS = [
  {
    title: 'Submit Partnership Proposal',
    description:
      'Outline your organization’s goals, target focus areas, and proposed events or programmes using the form below.',
  },
  {
    title: 'Admin & Ecosystem Review',
    description:
      'YERH administrators review your proposal in the Approval Queue and follow up to align on scope and timelines.',
  },
  {
    title: 'Partner Dashboard Activation',
    description:
      'Approved partners receive Partner role access on their verified YERH account to manage events and course proposals.',
  },
  {
    title: 'Launch Events & Programmes',
    description:
      'Publish approved sessions to the public Events catalogue, track bookings, and collaborate across the hub.',
  },
];

export function PartnershipsPage() {
  usePageTitle('Partnerships', {
    description:
      'Partner with YERH to host entrepreneurship workshops and bootcamps, propose LMS course themes, and empower youth-led enterprises across Kenya.',
    keywords: 'YERH partnerships, partner with YERH, youth entrepreneurship partner Kenya',
    canonicalPath: '/careers/partnerships',
  });

  return (
    <>
      <PageIntro
        eyebrow="Partnerships"
        title="Partner with YERH to accelerate young founders."
        description="Co-host transformative events, sponsor ecosystem programmes, propose training themes, and connect directly with emerging youth-led enterprises."
      />
      <section className="container section">
        <RolePerksSection
          eyebrow="PARTNER PERKS & BENEFITS"
          heading="What approved partners unlock on YERH"
          perks={PARTNER_PERKS}
        />

        <ApplicationProcessSection
          eyebrow="APPLICATION PROCESS"
          heading="How to become an ecosystem partner"
          steps={PARTNER_PROCESS}
        />

        <CareerCmsSections
          pathname="/careers/partnerships"
          eyebrow="ECOSYSTEM COLLABORATION"
          heading="Designed for high-impact partner programmes"
        />

        <div className="contact-grid careers-application-split" id="application-form">
          <div className="profile-panel careers-side-note">
            <p className="eyebrow">PARTNER APPLICATION</p>
            <h2>Built for ecosystem impact.</h2>
            <p>
              Your partnership proposal goes directly to YERH platform administrators for review. If
              you apply while signed in to a verified YERH account, Admin can unlock your Partner
              Dashboard immediately; otherwise, approved partners receive a secure 14-day invitation
              link by email.
            </p>
            <ul className="careers-checklist">
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Organize and submit virtual or
                physical events
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Access live attendee rosters and
                community circles
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Propose curated courses and track
                earnings &amp; royalty payouts
              </li>
            </ul>
          </div>

          <CareerApplicationForm
            track="partnership"
            heading="Submit a partnership application"
            lead="Share your organization’s mission and how you would like to collaborate with YERH."
            orgLabel="Organization / company"
            orgPlaceholder="e.g. Rift Valley Enterprise Foundation"
            focusLabel="Partnership focus"
            focusPlaceholder="e.g. Events, Bootcamps, Sponsorship, Market Access"
            messagePlaceholder="Describe the programmes, events, or support you want to co-deliver with YERH..."
            submitLabel="Submit partnership application"
          />
        </div>
      </section>
    </>
  );
}
