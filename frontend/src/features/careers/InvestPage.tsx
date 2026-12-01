import {
  BarChart3,
  CheckCircle2,
  FileCheck2,
  Landmark,
  LineChart,
  ShieldCheck,
  Store,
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

const INVEST_PERKS = [
  {
    icon: <FileCheck2 size={20} />,
    title: 'Incubation-Vetted Deal Flow',
    description:
      'Access youth enterprises that have completed validated business planning, mentor grading, and structured incubation milestones.',
  },
  {
    icon: <Store size={20} />,
    title: 'Real Market & Shop Traction',
    description:
      'Review approved venture products listed on the YERH Shop alongside sector demand and customer discovery evidence.',
  },
  {
    icon: <BarChart3 size={20} />,
    title: 'Transparent Cohort Provenance',
    description:
      'Evaluate ventures backed by verified university, hub, and mentor oversight with audited stage completion records.',
  },
  {
    icon: <Landmark size={20} />,
    title: 'Co-Design Grants & Challenges',
    description:
      'Launch targeted seed grants, fellowships, or pitch challenges directly through the YERH Opportunities hub.',
  },
  {
    icon: <LineChart size={20} />,
    title: 'Sector Traction Analytics',
    description:
      'Align capital deployment with high-traction Kenyan youth enterprise sectors backed by platform engagement insights.',
  },
  {
    icon: <ShieldCheck size={20} />,
    title: 'Audited Institutional Governance',
    description:
      'Every venture, institution, and milestone on YERH is overseen by platform administrators for accountability.',
  },
];

const INVEST_PROCESS = [
  {
    title: 'Submit Investment Inquiry',
    description:
      'Share your fund, syndicate, or grant thesis, target sectors, ticket range, and collaboration goals below.',
  },
  {
    title: 'Admin & Deal-Desk Review',
    description:
      'YERH platform administrators review your inquiry inside the Approval Queue and coordinate a tailored briefing.',
  },
  {
    title: 'Curated Deal-Flow Workspace',
    description:
      'Approved investors receive a secure invitation link unlocking the Investor Deal-Flow workspace to filter vetted ventures by sector, cohort, and graduation status.',
  },
  {
    title: 'Express Interest & Connect',
    description:
      'Submit funding, grant, or partnership interest directly on any vetted venture for moderated introductions through YERH administration.',
  },
];

export function InvestPage() {
  usePageTitle('Invest', {
    description:
      'Invest in vetted, incubation-ready youth enterprises across Kenya. Discover milestone-verified deal flow and co-design seed grants or impact funds with YERH.',
    keywords: 'YERH invest, invest in youth startups Kenya, impact investing Kenya, seed grants',
    canonicalPath: '/careers/invest',
  });

  return (
    <>
      <PageIntro
        eyebrow="Invest"
        title="Back vetted, incubation-ready youth enterprises."
        description="Discover high-potential Kenyan ventures completing structured incubation milestones, mentor assessments, and market validation on YERH."
      />
      <section className="container section">
        <RolePerksSection
          eyebrow="INVESTOR PERKS & ADVANTAGES"
          heading="Why investors and grantmakers partner with YERH"
          perks={INVEST_PERKS}
        />

        <ApplicationProcessSection
          eyebrow="ENGAGEMENT PROCESS"
          heading="How investing through YERH works"
          steps={INVEST_PROCESS}
        />

        <CareerCmsSections
          pathname="/careers/invest"
          eyebrow="CAPITAL & IMPACT"
          heading="Invest with confidence across verified pipelines"
        />

        <div className="contact-grid careers-application-split" id="application-form">
          <div className="profile-panel careers-side-note">
            <p className="eyebrow">INVESTMENT & FUNDING DESK</p>
            <h2>Connect directly with our administration team.</h2>
            <p>
              Whether you represent an angel syndicate, impact fund, philanthropic grant, or
              corporate innovation vehicle, your inquiry goes straight to platform administrators
              for dedicated follow-up.
            </p>
            <ul className="careers-checklist">
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Milestone-verified venture pipelines
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Transparent institution &amp; cohort
                provenance
              </li>
              <li>
                <CheckCircle2 size={16} aria-hidden="true" /> Co-branded opportunity &amp; challenge
                launches
              </li>
            </ul>
          </div>

          <CareerApplicationForm
            track="investor"
            heading="Submit an investment application"
            lead="Share your investment thesis, stage focus, or grant objectives with our admin team."
            orgLabel="Fund / syndicate / organization"
            orgPlaceholder="e.g. East Africa Youth Seed Fund"
            focusLabel="Investment / funding thesis"
            focusPlaceholder="e.g. Pre-seed equity, Climate & Agri grants, Revenue-based"
            messagePlaceholder="Share ticket sizes, sectors of interest, and how you would like to engage with YERH ventures..."
            submitLabel="Submit investment inquiry"
          />
        </div>
      </section>
    </>
  );
}
