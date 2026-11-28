import { Link } from 'react-router-dom';
import { useCatalog } from '../../app/useCatalog';
import { laravelModeEnabled } from '../../config/laravel';
import { PageIntro } from '../../shared/PageIntro';
import { usePageTitle } from '../../shared/usePageTitle';

export function PolicyPage() {
  const { site } = useCatalog();
  usePageTitle(laravelModeEnabled ? 'Privacy Policy' : 'Privacy in this preview');

  if (!laravelModeEnabled) {
    return (
      <>
        <PageIntro
          eyebrow="Privacy"
          title="Your browsing, simply explained."
          description="Information about the standalone YERH frontend."
        />
        <section className="container section policy-copy">
          <h2>Saved on your device</h2>
          <p>
            Bookmarked resources and development demo activity (profiles, drafts, discussions,
            memberships, mentorship requests, and learning progress) are saved in your browser’s
            local storage. Reset the demo from the Login page to remove its activity. This preview
            does not create accounts, collect analytics, or send form submissions to a server. You
            can remove bookmarks individually or clear this site’s browser data.
          </p>
          <h2>Email enquiries</h2>
          <p>
            The contact form prepares a draft in your email application. Your details stay in the
            page until you choose to open and send the draft. Reloading the page clears the form.
          </p>
          <h2>External destinations</h2>
          <p>
            YouTube videos, partner websites, and original publications open on external services
            with their own privacy practices.
          </p>
          <Link className="text-link" to="/contact">
            Contact the YERH team
          </Link>
        </section>
      </>
    );
  }

  return (
    <>
      <PageIntro
        eyebrow="Privacy"
        title="Your privacy, clearly explained."
        description="How the Youth Entrepreneurship Resource Hub (YERH) collects, uses, protects, and governs your personal information."
      />
      <section className="container section policy-copy">
        <h2>1. Information we collect</h2>
        <p>
          When you register or interact with YERH, we collect the details you provide — including
          your name, email address, location, institutional affiliation, venture profiles,
          marketplace listings, opportunity and career applications, forum discussions, event
          bookings, and payment verification references.
        </p>

        <h2>2. How we use your information</h2>
        <p>
          We use your information to verify accounts and institutional memberships, coordinate
          incubation and mentorship across approved schools, universities, and innovation hubs,
          synchronize enrolled learning courses and certificates with our Moodle LMS, process event
          registrations, and respond to contact enquiries.
        </p>

        <h2>3. Security, storage, and retention</h2>
        <p>
          Account passwords are stored using one-way cryptographic hashing, uploaded verification
          documents and payment receipts are stored in private server storage accessible only to
          authorized reviewers, and active sessions are protected with HttpOnly cookies and CSRF
          tokens.
        </p>

        <h2>4. Cookies and browser storage</h2>
        <p>
          YERH uses essential session cookies to keep you securely signed in and local browser
          storage to remember your bookmarked resources and cookie preferences. Review or update
          your preferences anytime on our <Link to="/cookies">Cookie Policy</Link> page.
        </p>

        <h2>5. Third-party services</h2>
        <p>
          Optional sign-in with Google, Moodle learning modules, embedded YouTube videos, and
          external partner links operate under their respective privacy policies. YERH does not sell
          your personal data to third parties.
        </p>

        <h2>6. Your rights &amp; contact</h2>
        <p>
          You may update your profile details from your account settings or request correction or
          deletion of your personal data by emailing{' '}
          <a href={`mailto:${site.contact.email}`}>{site.contact.email}</a> or reaching out through
          our <Link to="/contact">Contact page</Link>.
        </p>

        <Link className="text-link" to="/terms">
          Review Terms &amp; Conditions
        </Link>
      </section>
    </>
  );
}
