import { useState, type FormEvent } from 'react';
import { Award, CheckCircle2, FileCheck2, MapPin, Package, Printer, Truck } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import {
  findKenyaCounty,
  OUTSIDE_KENYA_VALUE,
  parseKenyaLocation,
} from '../../../domain/kenya-locations';
import {
  learningRepository,
  type CertificateDeliveryRecord,
  type CourseDetail,
} from '../../../services/laravel-learning-repository';
import { AccountLink } from '../../accounts/AccountLink';
import { KenyaLocationField } from '../../../shared/KenyaLocationField';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { errorText } from './WorkspaceActions';

const DELIVERY_STEPS: { key: CertificateDeliveryRecord['status']; label: string }[] = [
  { key: 'requested', label: 'Location submitted' },
  { key: 'printing', label: 'Printing certificate' },
  { key: 'dispatched', label: 'Dispatched (5–7 business days)' },
  { key: 'delivered', label: 'Delivered' },
];

function stepIndex(status?: string | null): number {
  const idx = DELIVERY_STEPS.findIndex((item) => item.key === status);
  return idx >= 0 ? idx : 0;
}

export function CourseCertificateCard({
  slug,
  courseTitle,
  enrolment,
  onSaved,
}: {
  slug: string;
  courseTitle: string;
  enrolment: CourseDetail['enrolment'];
  onSaved: () => void;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const isConfirmed = enrolment?.payment_status === 'confirmed';
  const delivery = enrolment?.delivery ?? null;
  const isLocked = delivery?.status === 'dispatched' || delivery?.status === 'delivered';

  const initialLocationString = delivery
    ? [delivery.county, delivery.town_city].filter(Boolean).join(' · ')
    : (profile?.location ?? '');
  const initialParsed = parseKenyaLocation(initialLocationString);

  const [editing, setEditing] = useState(false);
  const [recipientName, setRecipientName] = useState(
    delivery?.recipient_name ?? profile?.name ?? '',
  );
  const [phone, setPhone] = useState(delivery?.phone ?? '');
  const [locationPickerValue, setLocationPickerValue] = useState(initialLocationString);
  const [county, setCounty] = useState(
    delivery?.county ??
      (initialParsed.county === OUTSIDE_KENYA_VALUE
        ? initialParsed.outsideText
        : initialParsed.county),
  );
  const [townCity, setTownCity] = useState(
    delivery?.town_city ??
      ([initialParsed.subCounty, initialParsed.constituency]
        .filter((v, i, arr) => v && arr.indexOf(v) === i)
        .join(' · ') ||
        initialParsed.outsideText ||
        findKenyaCounty(initialParsed.county)?.capital ||
        ''),
  );
  const [deliveryAddress, setDeliveryAddress] = useState(delivery?.delivery_address ?? '');
  const [postalCode, setPostalCode] = useState(delivery?.postal_code ?? '');
  const [deliveryNotes, setDeliveryNotes] = useState(delivery?.delivery_notes ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  async function submitDelivery(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await learningRepository.requestCertificateDelivery(slug, {
        recipient_name: recipientName.trim(),
        phone: phone.trim(),
        county: county.trim(),
        town_city: townCity.trim(),
        delivery_address: deliveryAddress.trim(),
        postal_code: postalCode.trim() || undefined,
        delivery_notes: deliveryNotes.trim() || undefined,
      });
      setNotice(
        'Physical certificate delivery location saved! Once your modules are completed and your certificate is issued, printing and courier delivery take 5–7 business days.',
      );
      setEditing(false);
      onSaved();
    } catch (failure) {
      setError(errorText(failure));
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="course-certificate-section" aria-labelledby="course-certificate-heading">
      <div className="course-certificate-header">
        <span className="course-certificate-badge" aria-hidden="true">
          <Award size={20} />
        </span>
        <div>
          <p className="eyebrow">Certification &amp; Physical Delivery</p>
          <h2 id="course-certificate-heading">Earn Your Soft-Copy &amp; Printed Certificate</h2>
          <p className="course-certificate-lead">
            After completing all modules in <strong>{courseTitle}</strong>, you will receive an
            official <strong>soft-copy digital certificate</strong> and can also submit the location
            where you would like your <strong>printed physical certificate</strong> delivered (takes{' '}
            <strong>5–7 business days</strong> after issuance).
          </p>
        </div>
      </div>

      <div className="course-certificate-pillars">
        <div className="course-certificate-pillar">
          <FileCheck2 size={18} aria-hidden="true" />
          <div>
            <strong>1. Soft-Copy Digital Certificate</strong>
            <p>
              Automatically unlocked upon completing all course modules — downloadable as a verified
              digital record and printable PDF from your account.
            </p>
          </div>
        </div>
        <div className="course-certificate-pillar">
          <Printer size={18} aria-hidden="true" />
          <div>
            <strong>2. Printed Physical Certificate (5–7 Business Days)</strong>
            <p>
              Submit your preferred county, town, and street/pickup address below. Our team prints,
              verifies, and dispatches your hard-copy certificate within 5–7 business days.
            </p>
          </div>
        </div>
      </div>

      {notice && (
        <p role="status" className="account-status">
          {notice}
        </p>
      )}
      {error && (
        <p role="alert" className="account-error">
          {error}
        </p>
      )}

      {!profile ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Sign in and enrol in this course to unlock your soft-copy certificate and request
            physical delivery.
          </p>
          <AccountLink className="button button-gold">Sign in to get started</AccountLink>
        </div>
      ) : !profile.email_verified ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Verify your email address before submitting a certificate delivery location.
          </p>
          <Link to="/account" className="button">
            Verify email
          </Link>
        </div>
      ) : !isConfirmed ? (
        <div className="course-certificate-cta-bar">
          <p className="source-note" style={{ margin: 0 }}>
            Enrol in this course above — once your enrolment is confirmed, you can submit your
            physical certificate delivery location right here.
          </p>
        </div>
      ) : (
        <div className="course-certificate-fulfillment">
          {enrolment?.certificate_id && (
            <div className="course-certificate-digital-bar" role="status">
              <span>
                <CheckCircle2 size={16} aria-hidden="true" /> Your soft-copy certificate has been
                issued!
              </span>
              <a
                className="button button-gold"
                href={learningRepository.certificate(enrolment.certificate_id)}
                target="_blank"
                rel="noreferrer"
              >
                Download / Print Soft Copy
              </a>
            </div>
          )}

          {delivery && !editing ? (
            <div className="course-delivery-summary">
              <div className="course-delivery-summary-head">
                <div>
                  <strong>
                    <Truck size={16} aria-hidden="true" /> Physical Certificate Delivery Status
                  </strong>
                  <StatusIndicator status={delivery.status} />
                </div>
                {!isLocked && (
                  <button
                    type="button"
                    className="button button-outline"
                    onClick={() => {
                      setRecipientName(delivery.recipient_name);
                      setPhone(delivery.phone);
                      setLocationPickerValue(
                        [delivery.county, delivery.town_city].filter(Boolean).join(' · '),
                      );
                      setCounty(delivery.county);
                      setTownCity(delivery.town_city);
                      setDeliveryAddress(delivery.delivery_address);
                      setPostalCode(delivery.postal_code ?? '');
                      setDeliveryNotes(delivery.delivery_notes ?? '');
                      setEditing(true);
                    }}
                  >
                    Update delivery location
                  </button>
                )}
              </div>

              <ol
                className="course-delivery-steps"
                aria-label="Certificate print and dispatch steps"
              >
                {DELIVERY_STEPS.map((step, idx) => {
                  const current = stepIndex(delivery.status);
                  const state = idx < current ? 'done' : idx === current ? 'current' : 'upcoming';
                  return (
                    <li key={step.key} data-state={state}>
                      <span>{idx + 1}</span>
                      <strong>{step.label}</strong>
                    </li>
                  );
                })}
              </ol>

              <dl className="course-delivery-details">
                <div>
                  <dt>Recipient</dt>
                  <dd>
                    {delivery.recipient_name} · {delivery.phone}
                  </dd>
                </div>
                <div>
                  <dt>Destination</dt>
                  <dd>
                    {delivery.delivery_address}, {delivery.town_city}, {delivery.county}
                    {delivery.postal_code ? ` (${delivery.postal_code})` : ''}
                  </dd>
                </div>
                {(delivery.courier_name || delivery.tracking_number) && (
                  <div>
                    <dt>Courier &amp; Tracking</dt>
                    <dd>
                      {[delivery.courier_name, delivery.tracking_number]
                        .filter(Boolean)
                        .join(' · ')}
                    </dd>
                  </div>
                )}
              </dl>
              {delivery.admin_notes && (
                <p className="source-note" style={{ margin: 0 }}>
                  Fulfilment note: {delivery.admin_notes}
                </p>
              )}
            </div>
          ) : (
            <form className="course-delivery-form" onSubmit={(e) => void submitDelivery(e)}>
              <div className="course-delivery-form-head">
                <h3>
                  <MapPin size={17} aria-hidden="true" /> Submit Physical Certificate Delivery
                  Location
                </h3>
                <p className="source-note" style={{ margin: 0 }}>
                  Delivery takes <strong>5–7 business days</strong> once you complete all modules
                  and your certificate is printed.
                </p>
              </div>
              <div className="course-delivery-grid">
                <label>
                  Full name on certificate &amp; parcel
                  <input
                    name="recipient_name"
                    required
                    minLength={2}
                    maxLength={120}
                    value={recipientName}
                    onChange={(e) => setRecipientName(e.target.value)}
                    placeholder="e.g. Amina Ochieng"
                  />
                </label>
                <label>
                  Phone number for courier delivery
                  <input
                    name="phone"
                    type="tel"
                    required
                    minLength={7}
                    maxLength={40}
                    value={phone}
                    onChange={(e) => setPhone(e.target.value)}
                    placeholder="e.g. +254 712 345 678"
                  />
                </label>
                <div className="course-delivery-wide">
                  <KenyaLocationField
                    name="delivery_location"
                    label="Delivery County, Sub-County & Constituency"
                    value={locationPickerValue}
                    required
                    compact
                    onChange={(formatted, parts) => {
                      setLocationPickerValue(formatted);
                      if (parts.county === OUTSIDE_KENYA_VALUE) {
                        setCounty(parts.outsideText);
                        setTownCity(parts.outsideText);
                      } else {
                        setCounty(parts.county);
                        const sub = [parts.subCounty, parts.constituency]
                          .filter((v, i, arr) => v && arr.indexOf(v) === i)
                          .join(' · ');
                        setTownCity(sub || findKenyaCounty(parts.county)?.capital || parts.county);
                      }
                    }}
                  />
                </div>
                <label className="course-delivery-wide">
                  Street address, building, campus, or pickup station
                  <input
                    name="delivery_address"
                    required
                    minLength={4}
                    maxLength={300}
                    value={deliveryAddress}
                    onChange={(e) => setDeliveryAddress(e.target.value)}
                    placeholder="e.g. KCA University Main Campus, Gate A / G4S Pickup Point"
                  />
                </label>
                <label>
                  Postal code (optional)
                  <input
                    name="postal_code"
                    maxLength={30}
                    value={postalCode}
                    onChange={(e) => setPostalCode(e.target.value)}
                    placeholder="e.g. 00100"
                  />
                </label>
                <label>
                  Delivery notes (optional)
                  <input
                    name="delivery_notes"
                    maxLength={400}
                    value={deliveryNotes}
                    onChange={(e) => setDeliveryNotes(e.target.value)}
                    placeholder="Preferred pickup hours or landmark"
                  />
                </label>
              </div>
              <div className="workspace-row-actions">
                <button type="submit" className="button button-gold" disabled={busy}>
                  <Package size={16} aria-hidden="true" />
                  {busy
                    ? 'Saving delivery details…'
                    : delivery
                      ? 'Save updated location'
                      : 'Request physical certificate delivery'}
                </button>
                {editing && (
                  <button
                    type="button"
                    className="button button-outline"
                    onClick={() => setEditing(false)}
                  >
                    Cancel
                  </button>
                )}
              </div>
            </form>
          )}
        </div>
      )}
    </section>
  );
}
