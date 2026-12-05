import { Award, CheckCircle2, FileCheck2 } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import {
  learningRepository,
  type CourseDetail,
} from '../../../services/laravel-learning-repository';
import { AccountLink } from '../../accounts/AccountLink';

export function CourseCertificateCard({
  courseTitle,
  enrolment,
}: {
  courseTitle: string;
  enrolment: CourseDetail['enrolment'];
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const isConfirmed = enrolment?.payment_status === 'confirmed';

  return (
    <section className="course-certificate-section" aria-labelledby="course-certificate-heading">
      <div className="course-certificate-header">
        <span className="course-certificate-badge" aria-hidden="true">
          <Award size={20} />
        </span>
        <div>
          <p className="eyebrow">Certification</p>
          <h2 id="course-certificate-heading">Earn Your Digital Certificate</h2>
          <p className="course-certificate-lead">
            After completing all modules in <strong>{courseTitle}</strong>, you will receive an
            official <strong>digital certificate</strong> — downloadable as a verified digital
            record and printable PDF directly from your account.
          </p>
        </div>
      </div>

      <div className="course-certificate-pillars">
        <div className="course-certificate-pillar">
          <FileCheck2 size={18} aria-hidden="true" />
          <div>
            <strong>Verified Digital Certificate</strong>
            <p>
              Automatically unlocked upon completing all course modules — downloadable as a verified
              digital record and printable PDF anytime from your account.
            </p>
          </div>
        </div>
      </div>

      {!profile ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Sign in and enrol in this course to earn your digital certificate upon completion.
          </p>
          <AccountLink className="button button-gold">Sign in to get started</AccountLink>
        </div>
      ) : !profile.email_verified ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Verify your email address to enrol and earn your digital certificate.
          </p>
          <Link to="/account" className="button">
            Verify email
          </Link>
        </div>
      ) : !isConfirmed ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Enrol in this course above — once your enrolment is confirmed and you complete all
            modules, your digital certificate will unlock right here.
          </p>
        </div>
      ) : enrolment?.certificate_id ? (
        <div className="course-certificate-digital-bar" role="status">
          <span>
            <CheckCircle2 size={16} aria-hidden="true" /> Your digital certificate has been issued!
          </span>
          <a
            className="button button-gold"
            href={learningRepository.certificate(enrolment.certificate_id)}
            target="_blank"
            rel="noreferrer"
          >
            Download / Print Digital Certificate
          </a>
        </div>
      ) : (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Enrolment confirmed — complete all course modules to unlock your downloadable digital
            certificate right here.
          </p>
        </div>
      )}
    </section>
  );
}
