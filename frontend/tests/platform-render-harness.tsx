import assert from 'node:assert/strict';
import { renderToReadableStream, renderToStaticMarkup } from 'react-dom/server';
import { matchRoutes, MemoryRouter, Routes, Route } from 'react-router-dom';
import { createYerhRoutes } from '../src/app/routes';
import { ContentContext } from '../src/app/useCatalog';
import { DemoContext } from '../src/app/useDemo';
import { DemoCatalogOverlay } from '../src/app/DemoCatalogOverlay';
import { createDemoSeed } from '../src/services/demo-repository';
import { mockContentRepository } from '../src/services/mock-content-repository';
import { createCmsSnapshot } from '../src/services/cms-snapshot';
import { LoginPage } from '../src/features/demo/LoginPage';
import { AccountDialog } from '../src/features/accounts/AccountDialog';
import { accountDestination } from '../src/features/accounts/account-navigation';
import { JoinPage } from '../src/features/connect/JoinPage';
import { RegisterInstitutionPage } from '../src/features/careers/RegisterInstitutionPage';
import { MentorshipsPage } from '../src/features/careers/MentorshipsPage';
import { PartnershipsPage } from '../src/features/careers/PartnershipsPage';
import { InvestPage } from '../src/features/careers/InvestPage';
import { AboutPage } from '../src/features/info/AboutPage';
import { ApplicationsPage } from '../src/features/accounts/ApplicationsPage';
import { EventsPage } from '../src/features/benefits/EventsPage';
import { OpportunitiesPage, OpportunityDetail } from '../src/features/benefits/OpportunitiesPage';
import { RoleDashboard } from '../src/features/platform/workspace/RoleDashboard';
import { WorkspacePage } from '../src/features/platform/workspace/WorkspacePage';
import {
  OpportunityForm,
  MilestoneEditor,
} from '../src/features/platform/workspace/WorkspaceEditors';
import { CmsPage } from '../src/features/cms/CmsPage';
import { CmsPreview } from '../src/features/cms/CmsPreview';
import { RequireDemo } from '../src/features/demo/RequireDemo';
import { LearningPage } from '../src/features/resources/LearningPage';
import { GuestAccount } from '../src/features/accounts/GuestAccount';
import { InstitutionInvitationPage } from '../src/features/accounts/InstitutionInvitationPage';
import { useCatalog } from '../src/app/useCatalog';
import { applyDemoAction, type DemoState } from '../src/domain/demo';
import { DashboardLayout } from '../src/features/dashboard/DashboardLayout';
import { SiteLayout } from '../src/layout/SiteLayout';
import { DashboardCatalogue } from '../src/features/dashboard/DashboardCatalogue';
import { DashboardEvents } from '../src/features/dashboard/DashboardEvents';
import { ContentDetail } from '../src/features/content/ContentDetail';
import { DocumentPreviewer } from '../src/features/content/DocumentPreviewer';
import { MarketplacePage } from '../src/features/content/MarketplacePage';
import { PublicationsPage } from '../src/features/content/PublicationsPage';
import { DashboardCertificates } from '../src/features/dashboard/DashboardCertificates';
import { CertificatePage } from '../src/features/platform/incubation/CertificatePage';
import { StoriesSection } from '../src/features/home/StoriesSection';
import { UpdatesSection } from '../src/features/home/UpdatesSection';
import { UpcomingEventsSection } from '../src/features/home/UpcomingEventsSection';
import { SessionPage } from '../src/features/resources/SessionPage';
import { ProfilePage } from '../src/features/dashboard/ProfilePage';
import { dashboardAccess } from '../src/features/dashboard/dashboard-navigation';
import {
  dashboardBadges,
  dashboardUpdateKeys,
  dashboardUpdates,
  updatesForDestination,
} from '../src/features/dashboard/dashboard-notifications';
import { dashboardTitles } from '../src/features/dashboard/dashboard-overview';
import type { ReactNode } from 'react';

export async function checkPlatformRendering() {
  const state = createDemoSeed();
  const catalog = await mockContentRepository.loadCatalog();
  const snapshot = createCmsSnapshot(catalog, state);
  function page(
    path: string,
    id: string | null = null,
    child?: ReactNode,
    custom: DemoState = state,
    enabled = true,
  ) {
    const account = custom.accounts.find((a) => a.id === id) ?? null;
    return (
      <ContentContext.Provider value={catalog}>
        <DemoContext.Provider
          value={{
            state: { ...custom, activeAccountId: id },
            account,
            enabled,
            error: '',
            execute: () => false,
            reset: () => {},
            clearError: () => {},
          }}
        >
          <MemoryRouter initialEntries={[path]}>
            {child ?? (
              <DemoCatalogOverlay>
                <Routes>
                  <Route path="/" element={<StoriesSection />} />
                  <Route path="/demo" element={<LoginPage />} />
                  <Route path="/join" element={<JoinPage />} />
                  <Route path="/about" element={<AboutPage />} />
                  <Route path="/careers/institutions" element={<RegisterInstitutionPage />} />
                  <Route path="/careers/mentorships" element={<MentorshipsPage />} />
                  <Route path="/careers/partnerships" element={<PartnershipsPage />} />
                  <Route path="/careers/invest" element={<InvestPage />} />
                  <Route path="/apply" element={<ApplicationsPage />} />
                  <Route path="/events" element={<EventsPage />} />
                  <Route path="/sessions/:sessionId" element={<SessionPage />} />
                  <Route path="/marketplace" element={<MarketplacePage />} />
                  <Route path="/marketplace/:slug" element={<ContentDetail />} />
                  <Route path="/certificates/:id" element={<CertificatePage />} />
                  <Route path="/opportunities" element={<OpportunitiesPage />} />
                  <Route path="/opportunities/:slug" element={<OpportunityDetail />} />
                  <Route element={<SiteLayout />}>
                    <Route
                      path="/dashboard/learning/:courseId"
                      element={
                        <RequireDemo workspace capabilities={dashboardAccess.learning}>
                          <LearningPage dashboard />
                        </RequireDemo>
                      }
                    />
                  </Route>
                  <Route
                    path="/dashboard"
                    element={
                      <RequireDemo workspace>
                        <DashboardLayout />
                      </RequireDemo>
                    }
                  >
                    <Route index element={<RoleDashboard />} />
                    <Route path="profile" element={<ProfilePage />} />
                    <Route path="learning" element={<DashboardCatalogue kind="learning" />} />
                    <Route
                      path="opportunities"
                      element={
                        <RequireDemo capabilities={dashboardAccess.opportunities}>
                          <OpportunitiesPage dashboard />
                        </RequireDemo>
                      }
                    />
                    <Route
                      path="opportunities/:slug"
                      element={
                        <RequireDemo capabilities={dashboardAccess.opportunities}>
                          <OpportunityDetail dashboard />
                        </RequireDemo>
                      }
                    />
                    <Route path="events" element={<DashboardEvents />} />
                    <Route path="marketplace" element={<DashboardCatalogue kind="marketplace" />} />
                    <Route path="marketplace/:slug" element={<ContentDetail dashboard />} />
                    <Route path="certificates" element={<DashboardCertificates />} />
                    <Route path="workspace" element={<WorkspacePage />} />
                    <Route
                      path="cms"
                      element={
                        <RequireDemo capabilities={dashboardAccess.cms}>
                          <CmsPage />
                        </RequireDemo>
                      }
                    />
                  </Route>
                  <Route path="/learn" element={<LearningPage />} />
                  <Route path="/learn/:courseId" element={<LearningPage />} />
                  <Route
                    path="/account"
                    element={
                      <RequireDemo>
                        <GuestAccount />
                      </RequireDemo>
                    }
                  />
                  <Route
                    path="/account/certificates"
                    element={
                      <RequireDemo>
                        <DashboardCertificates publicAccount />
                      </RequireDemo>
                    }
                  />
                  <Route path="/account/invitations/:id" element={<InstitutionInvitationPage />} />
                </Routes>
              </DemoCatalogOverlay>
            )}
          </MemoryRouter>
        </DemoContext.Provider>
      </ContentContext.Provider>
    );
  }
  const render = (...args: Parameters<typeof page>) => renderToStaticMarkup(page(...args));
  let count = 0;
  for (const path of [
    '/join',
    '/apply',
    '/events',
    '/events?date=2026-11-20',
    '/opportunities',
    '/opportunities?status=closed',
    '/opportunities?status=upcoming',
  ]) {
    assert.ok(render(path).length > 400, path);
    count++;
  }
  // Feature every matching CMS-selected listing once, never promote an unselected one.
  const featuredState = structuredClone(state);
  featuredState.platform.opportunities = featuredState.platform.opportunities.map((o) => ({
    ...o,
    featured: true,
  }));
  featuredState.platform.opportunities.push({
    ...featuredState.platform.opportunities[0]!,
    id: 'hidden-featured-draft',
    slug: 'hidden-featured-draft',
    title: 'Hidden featured draft',
    status: 'draft',
  });
  const featuredHtml = render('/opportunities', null, undefined, featuredState);
  assert.ok(featuredHtml.includes('Featured opportunities'));
  assert.ok(!featuredHtml.includes('opportunity-featured-badge'));
  assert.equal((featuredHtml.match(/class="benefit-card /g) ?? []).length, 2);
  assert.equal((featuredHtml.match(/benefit-featured/g) ?? []).length, 2);
  assert.ok(!featuredHtml.includes('Hidden featured draft'));
  assert.ok(!featuredHtml.includes('Youth innovation pitch challenge'));
  assert.ok(!featuredHtml.includes('More opportunities'));
  const filteredHtml = render('/opportunities?category=Grant', null, undefined, featuredState);
  assert.equal((filteredHtml.match(/class="benefit-card /g) ?? []).length, 1);
  assert.ok(!filteredHtml.includes('Market access and technical support'));
  const unfeaturedState = structuredClone(state);
  unfeaturedState.platform.opportunities.forEach((o) => (o.featured = false));
  const unfeaturedHtml = render('/opportunities', null, undefined, unfeaturedState);
  assert.ok(!unfeaturedHtml.includes('Featured opportunities'));
  assert.ok(unfeaturedHtml.includes('All opportunities'));
  const emptyHtml = render('/opportunities?q=no-such-opportunity', null, undefined, featuredState);
  assert.ok(emptyHtml.includes('No opportunities match these filters.'));
  assert.ok(!emptyHtml.includes('Featured opportunities'));
  const mixedHtml = render('/opportunities');
  assert.ok(mixedHtml.includes('More opportunities'));
  assert.equal((mixedHtml.match(/class="benefit-card /g) ?? []).length, 2);
  count += 5;
  function renderAccount(mode: 'login' | 'register', enabled = true) {
    return render(
      '/',
      null,
      <AccountDialog mode={mode} search="" onClose={() => {}} />,
      state,
      enabled,
    );
  }
  const login = renderAccount('login');
  const register = renderAccount('register');
  const demo = render('/demo');
  assert.ok(login.includes('id="account-title">Select your institution</h2>'));
  assert.ok(login.includes('institution-sign-in.webp'));
  assert.ok(login.includes('<dialog class="account-dialog account-institution-dialog"'));
  assert.ok(login.includes('Close account dialog'));
  assert.ok(login.includes('value="yerh"'));
  assert.ok(login.includes('Lakeview Demo High School'));
  assert.ok(!login.includes('name="email"'));
  assert.ok(!login.includes('demo-account-grid'));
  assert.ok(register.includes('Create your account'));
  for (const field of ['name', 'email', 'location', 'terms', 'institution'])
    assert.ok(register.includes(`name="${field}"`), field);
  assert.ok(register.includes('Already have an account?'));
  assert.ok(register.includes('Continue with Google'));
  assert.ok(register.includes('href="/demo"'));
  assert.ok(demo.includes('demo-account-grid'));
  for (const role of [
    'Guest',
    'Youth Entrepreneur / Learner',
    'Mentor',
    'Partner',
    'Investor',
    'Content Manager',
    'Platform Administrator',
  ])
    assert.ok(demo.includes(`Login as ${role}`), role);
  assert.ok(render('/join').includes('pathway-options'));
  const team = catalog.team;
  assert.ok(team);
  const about = render('/about#our-team');
  assert.ok(about.includes('id="our-team"'));
  assert.ok(about.includes(team.groupPhoto.image));
  const visibleTeam = team.members.filter((member) => !member.hidden);
  assert.equal((about.match(/aria-haspopup="dialog"/g) ?? []).length, visibleTeam.length);
  for (const member of visibleTeam) {
    assert.ok(
      about.includes(
        member.vacant
          ? `View open role details for ${member.role}`
          : `View profile for ${member.name}`,
      ),
    );
  }
  for (const mode of ['login', 'register'] as const) {
    const production = renderAccount(mode, false);
    assert.ok(
      production.includes(mode === 'login' ? 'Select your institution' : 'Continue with Google'),
    );
    assert.ok(!production.includes('name="email"'));
    assert.ok(!production.includes('href="/demo"'));
  }
  assert.equal(
    accountDestination('?redirect=%2Fopportunities%3Fstatus%3Dall%23results', '/dashboard'),
    '/opportunities?status=all#results',
  );
  for (const target of [
    'https://example.test',
    '//example.test',
    '/\\example.test',
    '/_/..//example.test',
    '/login',
    '/register',
    '/demo',
  ])
    assert.equal(
      accountDestination(`?redirect=${encodeURIComponent(target)}`, '/dashboard'),
      '/dashboard',
      target,
    );
  assert.ok(render('/apply').includes('Sign in before applying'));
  assert.ok(!render('/apply', 'demo-guest').includes('<option value="admin">'));
  assert.ok(!render('/dashboard/cms', 'demo-guest').includes('Dashboard navigation'));
  assert.ok(render('/dashboard/cms', 'demo-founder').includes('different role'));
  for (const account of state.accounts.filter((row) => row.role !== 'guest')) {
    const html = render('/dashboard', account.id);
    assert.ok(html.includes(account.name.split(' ')[0]!));
    assert.ok(html.includes(dashboardTitles[account.role]));
    assert.ok(html.includes('aria-controls="dashboard-menu"'));
    assert.ok(html.includes('aria-controls="feiso-mobile-drawer"'));
    assert.ok(html.includes('aria-label="Open site menu"'));
    assert.match(html, /aria-label="Notifications[,"]/);
    assert.ok(!html.includes('aria-label="Search the hub"'));
    assert.ok(html.includes('aria-label="Dashboard navigation"'));
    count++;
  }
  assert.ok(!render('/dashboard', 'demo-guest').includes('/dashboard/cms'));
  const guestDashboard = render('/dashboard', 'demo-guest');
  assert.ok(!guestDashboard.includes('Dashboard navigation'));
  const guestProfile = render('/account', 'demo-guest');
  for (const link of ['/learn', '/events', '/account/certificates'])
    assert.ok(guestProfile.includes(`href="${link}"`));
  assert.ok(guestProfile.includes('Submit application'));
  assert.ok(guestProfile.includes('Affiliated university or hub'));
  assert.ok(!guestProfile.includes('Lakeview Demo High School'));
  const guestCourses = render('/learn', 'demo-guest');
  assert.ok(guestCourses.includes('General Courses'));
  assert.ok(guestCourses.includes('Apply for incubation'));
  const founderProfile = render('/dashboard/profile', 'demo-founder');
  assert.ok(founderProfile.includes('Submit role change request'));
  assert.ok(!founderProfile.includes('Manage your personal details, community profile, and role.'));
  assert.ok(!founderProfile.includes('<h1>Profile</h1>'));
  const coursesInDashboard = render('/dashboard/learning?category=Getting+started', 'demo-founder');
  assert.ok(
    coursesInDashboard.includes(
      '/dashboard/learning/business-foundations?category=Getting+started',
    ),
  );
  assert.ok(!coursesInDashboard.includes('/dashboard/learning/growing-your-business'));
  assert.ok(
    /href="\/dashboard\/learning\/business-foundations[^"]*"[^>]*aria-haspopup="dialog"|aria-haspopup="dialog"[^>]*href="\/dashboard\/learning\/business-foundations/.test(
      coursesInDashboard,
    ),
    'Dashboard course opens a confirmation',
  );
  assert.ok(
    /aria-haspopup="dialog"[^>]*href="\/learn\/business-foundations|href="\/learn\/business-foundations"[^>]*aria-haspopup="dialog"/.test(
      guestCourses,
    ),
    'Public course opens a confirmation',
  );
  const coursePath = '/dashboard/learning/business-foundations';
  const matchedCourse = matchRoutes(createYerhRoutes(), coursePath);
  assert.equal(matchedCourse?.at(-1)?.route.path, 'dashboard/learning/:courseId');
  assert.equal(
    matchedCourse?.some(({ route }) => route.path === 'dashboard'),
    false,
  );
  const courseFromDashboard = render(coursePath + '?category=Getting+started', 'demo-founder');
  assert.match(
    courseFromDashboard,
    /<a[^>]*href="\/dashboard"[^>]*>.*?<span class="sr-only">Home<\/span><\/a>/,
  );
  assert.match(courseFromDashboard, /aria-label="Home"/);
  assert.doesNotMatch(courseFromDashboard, /aria-label="Dashboard navigation"/);
  assert.match(courseFromDashboard, /\/dashboard\/learning\?category=Getting\+started/);
  const founderOpportunities = render('/dashboard/opportunities', 'demo-founder');
  assert.match(founderOpportunities, /href="\/dashboard\/opportunities\/demo-seed-grant"/);
  assert.match(
    founderOpportunities,
    /<a[^>]*href="\/dashboard"[^>]*>.*?<span class="sr-only">Home<\/span><\/a>/,
  );
  assert.ok(!founderOpportunities.includes('tab=applications'));
  assert.ok(founderOpportunities.includes('view=applications'));
  const opportunitiesState = structuredClone(state);
  const applicationsPath = '/dashboard/opportunities?view=applications';
  const motivation = 'Our retail venture can use this opportunity to reach new customers.';
  opportunitiesState.platform.opportunityApplications.push({
    id: 'test-founder-opportunity-application',
    opportunityId: 'demo-seed-grant',
    accountId: 'demo-founder',
    ventureId: 'demo-venture-green',
    motivation,
    status: 'submitted',
    createdAt: '2026-11-20T09:00:00Z',
  });
  assert.ok(
    render(applicationsPath, 'demo-founder', undefined, opportunitiesState).includes(
      'View application for Youth venture seed grant',
    ),
  );
  const applicationPath = applicationsPath + '&application=test-founder-opportunity-application';
  assert.ok(
    render(applicationPath, 'demo-founder', undefined, opportunitiesState).includes(motivation),
  );
  const otherLearnerApplication = render(
    applicationPath,
    'demo-mentee',
    undefined,
    opportunitiesState,
  );
  assert.ok(otherLearnerApplication.includes('This application is unavailable.'));
  assert.ok(!otherLearnerApplication.includes(motivation));
  assert.match(
    render('/dashboard/opportunities/demo-seed-grant', 'demo-founder'),
    /href="\/dashboard\/opportunities"[^>]*>[^<]*All opportunities/,
  );
  assert.doesNotMatch(
    render('/dashboard/opportunities', 'demo-mentor'),
    /Youth venture seed grant/,
  );
  const futureStart = new Date(Date.now() + 86_400_000).toISOString();
  const futureEnd = new Date(Date.now() + 90_000_000).toISOString();
  const eventState = {
    ...state,
    sessions: state.sessions.map((session) =>
      session.id === 'demo-customer-discovery'
        ? { ...session, startsAt: futureStart, endsAt: futureEnd }
        : session,
    ),
  };
  const dashboardEvents = render(
    '/dashboard/events?category=Workshops',
    'demo-founder',
    undefined,
    eventState,
  );
  assert.ok(!dashboardEvents.includes('dashboard-events-title'));
  assert.ok(
    dashboardEvents.includes('/dashboard/events/demo-customer-discovery?category=Workshops'),
  );
  assert.ok(!dashboardEvents.includes('/dashboard/events/demo-digital-launch'));
  assert.ok(dashboardEvents.includes('Past events archive'));
  assert.ok(!dashboardEvents.includes('Innovation and Entrepreneurship Bootcamp'));
  const archive = render('/dashboard/events?view=past', 'demo-founder');
  assert.ok(archive.includes('Innovation and Entrepreneurship Bootcamp'));
  const myEvents = render('/dashboard/events?view=mine', 'demo-mentee', undefined, eventState);
  assert.ok(myEvents.includes('Upcoming &amp; ongoing'));
  assert.ok(myEvents.includes('Customer discovery studio'));
  assert.ok(myEvents.includes('You have no past bookings yet.'));
  assert.ok(!myEvents.includes('Innovation and Entrepreneurship Bootcamp'));
  const pastBookings = render('/dashboard/events?view=mine', 'demo-mentee', undefined, {
    ...eventState,
    registrations: eventState.registrations.map((registration) =>
      registration.sessionId === 'demo-customer-discovery' &&
      registration.memberId === 'demo-mentee'
        ? { ...registration, status: 'attended' }
        : registration,
    ),
  });
  assert.ok(
    pastBookings.indexOf('Past events') < pastBookings.indexOf('Customer discovery studio'),
  );
  assert.ok(!pastBookings.includes('Attended'));
  const dashboardMarket = render('/dashboard/marketplace?category=Agribusiness', 'demo-founder');
  assert.ok(
    dashboardMarket.includes(
      '/dashboard/marketplace/comfort-worms-and-insects?category=Agribusiness',
    ),
  );
  assert.ok(!dashboardMarket.includes('/dashboard/marketplace/joyride-medical-center'));
  assert.ok(!dashboardMarket.includes('page-intro'));
  const marketListing = render('/dashboard/marketplace/comfort-worms-and-insects', 'demo-founder');
  assert.ok(marketListing.includes('Back to Marketplace'));
  assert.ok(!marketListing.includes('discovery-sidebar'));
  assert.ok(!marketListing.includes('Keep exploring'));
  const publicMarketplace = render('/marketplace');
  assert.ok(publicMarketplace.includes('aria-label="Marketplace sectors"'));
  assert.ok(!publicMarketplace.includes('Browse by sector'));
  assert.ok(publicMarketplace.includes('href="/marketplace?category=Healthcare"'));
  assert.ok(publicMarketplace.includes('aria-label="Advertisements"'));
  assert.ok(!publicMarketplace.includes('href="/marketplace/joyride-medical-center"'));
  const publicSector = render('/marketplace?category=Healthcare');
  assert.ok(publicSector.includes('href="/marketplace/joyride-medical-center"'));
  assert.ok(!publicSector.includes('href="/marketplace/comfort-worms-and-insects"'));
  assert.ok(publicSector.includes('Explore other sectors'));
  assert.ok(publicSector.includes('href="/marketplace?category=Agribusiness"'));
  const publicListing = render('/marketplace/joyride-medical-center');
  assert.ok(publicListing.includes('href="/marketplace?category=Healthcare"'));
  assert.ok(publicListing.includes('aria-label="Advertisements"'));
  assert.ok(render('/account/certificates', 'demo-guest').includes('No certificates yet'));
  const course = catalog.courses[0]!;
  const completedGuest = structuredClone(state);
  completedGuest.platform.enrollments['demo-guest'] = [course.id];
  completedGuest.progress['demo-guest'] = [...course.lessonIds];
  const completedCourse = render('/learn/' + course.id, 'demo-guest', undefined, completedGuest);
  assert.ok(completedCourse.includes('Course completed'));
  assert.ok(completedCourse.includes('Track your certificate'));
  assert.ok(
    render('/account/certificates', 'demo-guest', undefined, completedGuest).includes(
      'Awaiting issuance',
    ),
  );
  const courseQueue = render(
    '/dashboard/workspace?tab=certificates&view=courses',
    'demo-admin',
    undefined,
    completedGuest,
  );
  assert.ok(courseQueue.includes('Course certificates ready to issue'));
  assert.ok(courseQueue.includes('Ready to issue'));
  assert.ok(courseQueue.includes('Issue certificate:'));
  assert.ok(courseQueue.includes(course.title));
  const issuedGuest = applyDemoAction(
    { ...completedGuest, activeAccountId: 'demo-admin' },
    {
      type: 'certificate-issue',
      id: 'guest-course-render-certificate',
      accountId: 'demo-guest',
      courseId: course.id,
      now: '2026-11-19T09:00:00Z',
    },
  );
  assert.ok(
    render('/account/certificates', 'demo-guest', undefined, issuedGuest).includes(
      '/certificates/guest-course-render-certificate',
    ),
  );
  const verification = render(
    '/certificates/guest-course-render-certificate',
    'demo-guest',
    undefined,
    issuedGuest,
  );
  assert.ok(verification.includes('Course completion certificate'));
  assert.ok(verification.includes('Print certificate'));
  assert.ok(!render('/dashboard', 'demo-mentor').includes('tab=approvals'));
  const mentorDashboard = render('/dashboard', 'demo-mentor');
  assert.ok(mentorDashboard.includes('aria-label="Notifications, 1 update"'));
  assert.ok(mentorDashboard.includes('Mentorship requests to review'));
  assert.ok(!mentorDashboard.includes('Pending connection requests'));
  const mentor = state.accounts.find(({ id }) => id === 'demo-mentor')!;
  const readKeys = new Set(dashboardUpdateKeys(dashboardUpdates(state, mentor)));
  const replacement = {
    ...state,
    requests: state.requests.map((request) => ({ ...request, id: `new-${request.id}` })),
  };
  const newKeys = dashboardUpdateKeys(dashboardUpdates(replacement, mentor));
  assert.equal(newKeys.length, readKeys.size);
  assert.equal(newKeys.filter((key) => !readKeys.has(key)).length, 1);
  const founderDashboard = render('/dashboard', 'demo-founder');
  assert.ok(founderDashboard.includes('Pending connection requests'));
  assert.ok(!founderDashboard.includes('Mentorship requests to review'));
  assert.ok(render('/dashboard', 'demo-partner').includes('Partner tools'));
  assert.ok(render('/dashboard', 'demo-investor').includes('Investor tools'));
  const teamEditor = render('/dashboard/cms?module=team', 'demo-editor');
  assert.ok(teamEditor.includes(`Members <small>${team.members.length} entries`));
  assert.match(
    teamEditor,
    /<a(?=[^>]*href="\/dashboard\/cms\?module=team")(?=[^>]*aria-current="page")[^>]*>/,
  );

  const now = '2026-11-16T10:00:00Z';
  const memberId = 'member-dashboard-test';
  const joined = applyDemoAction(state, {
    type: 'signup',
    id: memberId,
    name: 'Dashboard Tester',
    email: 'dash@example.test',
    location: 'Nairobi',
    phone: '',
    ageRange: '',
    consent: true,
    now,
  });
  const pending = applyDemoAction(joined, {
    type: 'role-apply',
    id: 'test-role',
    role: 'mentor',
    motivation: 'Apply to guide entrepreneurs in developing viable ideas.',
    organisation: '',
    expertise: 'Business operations',
    now,
  });
  const pendingOverview = render('/account', memberId, undefined, pending);
  assert.ok(pendingOverview.includes('pending review'));
  assert.ok(!pendingOverview.includes('tab=mentees'));
  const admin = applyDemoAction(pending, { type: 'login', accountId: 'demo-admin' });
  const adminDashboard = render('/dashboard', 'demo-admin', undefined, admin);
  assert.ok(
    render('/dashboard/workspace?tab=institutions', 'demo-admin').includes('Add institution'),
  );
  const hub = 'activation-test-hub';
  const agreementsPage = `/dashboard/workspace?tab=institutions&record=${hub}&area=agreements`;
  let onboarding = applyDemoAction(admin, {
    type: 'institution-create',
    id: hub,
    kind: 'hub',
    name: 'Activation Test Hub',
    adminId: '',
    amount: 0,
    now,
  });
  const missingAgreement = render(agreementsPage, 'demo-admin', undefined, onboarding);
  assert.match(missingAgreement, /Portal activation/);
  assert.match(missingAgreement, /Upload the signed PDF/);
  assert.doesNotMatch(missingAgreement, /Activate institution/);
  onboarding = applyDemoAction(onboarding, {
    type: 'institution-proof',
    id: hub,
    name: 'test-agreement.pdf',
    data: 'data:application/pdf;base64,JVBERi0xLjQK',
    now,
  });
  const uploaded = render(agreementsPage, 'demo-admin', undefined, onboarding);
  assert.match(uploaded, /Signed agreement uploaded/);
  assert.match(uploaded, /Give an unassigned account the/);
  assert.doesNotMatch(uploaded, /Activate institution/);
  onboarding = applyDemoAction(onboarding, {
    type: 'account-admin',
    accountId: memberId,
    role: 'school_admin',
    now,
  });
  assert.match(render(agreementsPage, 'demo-admin', undefined, onboarding), /Assign administrator/);
  onboarding = applyDemoAction(onboarding, {
    type: 'institution-assign-admin',
    id: hub,
    adminId: memberId,
    now,
  });
  assert.match(render(agreementsPage, 'demo-admin', undefined, onboarding), /Activate institution/);
  onboarding = applyDemoAction(onboarding, { type: 'institution-activate', id: hub, now });
  onboarding = applyDemoAction(
    { ...onboarding, activeAccountId: memberId },
    {
      type: 'institution-invite',
      id: 'hub-progress-test-invitation',
      institutionId: hub,
      name: 'Hub Progress Learner',
      email: 'hub-progress-learner@example.test',
      now,
    },
  );
  onboarding = applyDemoAction(
    { ...onboarding, activeAccountId: null },
    {
      type: 'institution-invite-accept',
      id: 'hub-progress-test-invitation',
      accountId: 'hub-progress-learner',
      location: 'Nairobi',
      consent: true,
      now,
    },
  );
  const progressPage = '/dashboard/workspace?tab=school&view=progress';
  const hubProgress = render(progressPage, memberId, undefined, onboarding);
  assert.match(
    render('/dashboard', memberId, undefined, onboarding),
    /Institutional Administrator · Activation Test Hub/,
  );
  assert.match(
    render('/dashboard', 'demo-university-staff'),
    /Institutional Administrator · Lakeside Demo University/,
  );
  assert.match(hubProgress, /<h2>Activation Test Hub<\/h2>/);
  const hubMembers = render('/dashboard/workspace?tab=school', memberId, undefined, onboarding);
  assert.ok(/view=invitations[^"]*"[^>]*>Invitations/.test(hubMembers), 'Invitations tab');
  assert.ok(/tab=programme-payments[^"]*"[^>]*>Payments/.test(hubMembers), 'Payments sidebar link');
  assert.doesNotMatch(
    hubMembers,
    /view=programme-payments|aria-label="member invitations"|Invite members/,
  );
  const invitations = render(
    '/dashboard/workspace?tab=school&view=invitations',
    memberId,
    undefined,
    onboarding,
  );
  assert.match(invitations, /Invite members/);
  assert.match(invitations, /aria-label="member invitations"/);
  assert.doesNotMatch(invitations, /aria-label="members"/);
  assert.match(
    render('/dashboard/workspace?tab=programme-payments', memberId, undefined, onboarding),
    /aria-label="programme payments and certificates"/,
  );
  assert.doesNotMatch(render('/dashboard', 'demo-school'), /tab=programme-payments/);
  assert.match(hubProgress, /Member Progress/);
  assert.match(hubProgress, /Hub Progress Learner/);
  assert.match(hubProgress, /Create a venture/);
  assert.match(hubProgress, /Export CSV/);
  assert.doesNotMatch(hubProgress, /Demo Green Basket/);
  const beneficiaryDashboard = render('/dashboard', 'hub-progress-learner', undefined, onboarding);
  assert.match(
    beneficiaryDashboard,
    /Launch or continue a venture pathway with Activation Test Hub/,
  );
  const universityProgress = render(progressPage, 'demo-university-staff', undefined, onboarding);
  assert.match(universityProgress, /Demo Green Basket/);
  assert.doesNotMatch(universityProgress, /Hub Progress Learner/);
  const universityVenture = render(
    progressPage + '&member=demo-founder&venture=demo-venture-green',
    'demo-university-staff',
    undefined,
    onboarding,
  );
  assert.match(universityVenture, /aria-label="pathway stages"/);
  assert.match(
    universityVenture,
    /Getting Started[\s\S]*Intermediate \/ Advanced[\s\S]*Funding \(Aid\)/,
  );
  assert.doesNotMatch(
    render(
      progressPage + '&member=hub-progress-learner',
      'demo-university-staff',
      undefined,
      onboarding,
    ),
    /Hub Progress Learner/,
  );
  const contactState = applyDemoAction(
    { ...onboarding, activeAccountId: 'demo-admin' },
    {
      type: 'institution-access',
      id: hub,
      accountId: 'demo-guest',
      access: 'view',
      now,
    },
  );
  const contactReport = render(
    `/dashboard/workspace?tab=school&institution=${hub}&view=programme-payments`,
    'demo-guest',
    undefined,
    contactState,
  );
  assert.match(contactReport, /Hub Progress Learner/);
  assert.doesNotMatch(contactReport, /certificate fees appear|Invite member/i);
  assert.doesNotMatch(
    render(
      `/dashboard/workspace?tab=programme-payments&institution=${hub}`,
      'demo-guest',
      undefined,
      contactState,
    ),
    /aria-label="programme payments and certificates"/,
  );
  assert.match(
    render(
      `/dashboard/workspace?tab=institutions&record=${hub}&area=progress`,
      'demo-admin',
      undefined,
      onboarding,
    ),
    /Hub Progress Learner/,
  );
  assert.ok(adminDashboard.includes('Role requests to review'));
  assert.match(adminDashboard, /Approval queue<span class="dashboard-nav-badge"/);
  assert.ok(!adminDashboard.includes('href="/dashboard/certificates"'));
  const operator = admin.accounts.find((account) => account.id === 'demo-admin')!;
  const adminUpdates = dashboardUpdates(admin, operator);
  const approvalHref = '/dashboard/workspace?tab=approvals';
  const roles = updatesForDestination(adminUpdates, approvalHref + '&view=roles');
  const roleKeys = dashboardUpdateKeys(roles);
  assert.ok(roleKeys.length > 0);
  assert.ok(
    !dashboardUpdateKeys(updatesForDestination(adminUpdates, approvalHref)).some((key) =>
      roleKeys.includes(key),
    ),
  );
  assert.equal(
    dashboardBadges(adminUpdates, new Set(roleKeys)).get(approvalHref),
    (dashboardBadges(adminUpdates, new Set()).get(approvalHref) ?? 0) - roleKeys.length,
  );
  const approved = applyDemoAction(admin, {
    type: 'role-review',
    id: 'test-role',
    decision: 'approved',
    reason: 'Approved for the mentoring programme.',
    now,
  });
  const approvedOverview = render('/dashboard', memberId, undefined, approved);
  assert.ok(approvedOverview.includes(dashboardTitles.mentor));
  assert.ok(approvedOverview.includes('tab=mentees'));
  assert.ok(approvedOverview.includes('Approved for the mentoring programme.'));
  assert.ok(approvedOverview.includes('Role request decisions'));
  assert.ok(approvedOverview.includes('/dashboard/profile#role-access'));
  const approvedMember = approved.accounts.find((account) => account.id === memberId)!;
  assert.ok(
    dashboardUpdateKeys(dashboardUpdates(approved, approvedMember)).includes(
      '/dashboard/applications:test-role:approved',
    ),
  );

  assert.ok(!render('/dashboard', 'demo-partner').includes('Administration'));
  for (const [id, tab, expected] of [
    ['demo-founder', 'ventures', 'Add venture'],
    ['demo-founder', 'products', 'Add product'],
    ['demo-mentor', 'course-proposals', 'Propose a course'],
    ['demo-admin', 'admin-courses', 'Course catalogue'],
  ] as const) {
    const stream = await renderToReadableStream(page(`/dashboard/workspace?tab=${tab}`, id));
    await stream.allReady;
    assert.ok((await new Response(stream).text()).includes(expected));
    count++;
  }
  for (const [id, tabs] of [
    ['demo-founder', ['ventures', 'products', 'incubation']],
    ['demo-mentor', ['mentor', 'mentees']],
    ['demo-partner', ['organisation', 'opportunities', 'applicants', 'discovery']],
    ['demo-investor', ['organisation', 'opportunities']],
    [
      'demo-admin',
      [
        'approvals',
        'users',
        'certificates',
        'reports',
        'payments',
        'institutions',
        'manage-ventures',
        'manage-products',
      ],
    ],
    ['demo-school', ['school', 'member-results', 'ventures', 'products', 'incubation']],
  ] as const) {
    for (const tab of tabs) {
      assert.ok(render(`/dashboard/workspace?tab=${tab}`, id).length > 1000);
      count++;
    }
  }
  const trainingPreview = structuredClone(state);
  assert.ok(render('/dashboard/learning', 'demo-founder').includes('Incubation Pathway'));
  assert.ok(render('/dashboard/learning', 'demo-founder').includes('General Courses'));
  assert.ok(render('/learn/business-foundations', 'demo-founder').includes('Pay upfront'));
  assert.ok(!render('/learn/business-foundations', 'demo-mentor').includes('Watch original video'));
  const submittedListing = applyDemoAction(
    { ...state, activeAccountId: 'demo-founder' },
    {
      type: 'product-save',
      now: '2026-11-10T09:00:00Z',
      product: {
        id: 'submitted-listing',
        ventureId: 'demo-venture-green',
        ownerId: 'demo-founder',
        name: 'Demo seedling starter kit',
        description: 'A collection of pots and seeds for new home growers.',
        price: 120,
        status: 'pending',
      },
    },
  );
  const launchedVenture = applyDemoAction(submittedListing, {
    type: 'incubation-apply',
    now: '2026-11-10T09:01:00Z',
    id: 'seedling-incubation',
    ventureId: 'demo-venture-green',
    goal: 'Validate the product with prospective home growers.',
    productIds: ['submitted-listing'],
  });
  const approvals = render(
    '/dashboard/workspace?tab=approvals',
    'demo-admin',
    undefined,
    launchedVenture,
  );
  assert.ok(approvals.includes('Product listings'));
  assert.ok(approvals.includes('Review listing'));
  assert.ok(approvals.includes('Demo seedling starter kit'));
  assert.ok(!approvals.includes('Review application'));
  const incubationApprovals = render(
    '/dashboard/workspace?tab=approvals&view=incubation',
    'demo-admin',
    undefined,
    launchedVenture,
  );
  assert.ok(incubationApprovals.includes('Review application'));
  assert.ok(incubationApprovals.includes('Demo seedling starter kit'));
  assert.ok(!incubationApprovals.includes('Review listing'));
  const founderCertificatePreview = structuredClone(launchedVenture);
  founderCertificatePreview.platform.training.credentials.push({
    id: 'founder-stage-certificate',
    incubationId: 'seedling-incubation',
    learnerId: 'demo-founder',
    kind: 'getting-started',
    issuedAt: now,
    issuedBy: 'demo-admin',
  });
  const founderCertificate = render(
    '/certificates/founder-stage-certificate',
    'demo-founder',
    undefined,
    founderCertificatePreview,
  );
  assert.ok(founderCertificate.includes('Achievements'));
  assert.ok(founderCertificate.includes('Customer discovery'));
  assert.ok(!founderCertificate.includes('Classification'));
  const submittedVenture = applyDemoAction(
    { ...state, activeAccountId: 'demo-school' },
    {
      type: 'venture-save',
      now: '2026-11-10T09:02:00Z',
      venture: {
        id: 'submitted-school-venture',
        ownerId: 'demo-school',
        groupId: 'demo-school-group',
        name: 'School garden project',
        description: 'The student team grows seedlings for nearby home gardens.',
        sector: 'Agriculture',
        stage: 'Pilot',
        location: 'Nairobi',
        status: 'pending',
      },
    },
  );
  const ventureApprovals = render(
    '/dashboard/workspace?tab=approvals&view=ventures',
    'demo-admin',
    undefined,
    submittedVenture,
  );
  assert.ok(!ventureApprovals.includes('School garden project'));
  const founderProducts = render(
    '/dashboard/workspace?tab=products&product=' +
      submittedListing.platform.products.find(
        (product) => product.name === 'Demo seedling starter kit',
      )!.id,
    'demo-founder',
    undefined,
    submittedListing,
  );
  assert.ok(founderProducts.includes('Switch demo role to review'));
  const reviewLink = founderProducts.match(/href="(\/demo\?redirect=[^"]+)"/)?.[1];
  assert.ok(reviewLink);
  const destination = accountDestination(
    new URL(reviewLink, 'http://127.0.0.1').search,
    '/dashboard',
  );
  assert.equal(destination, '/dashboard/workspace?tab=approvals');
  const sameBrowserAdmin = applyDemoAction(submittedListing, {
    type: 'login',
    accountId: 'demo-admin',
  });
  assert.ok(
    render(destination, 'demo-admin', undefined, sameBrowserAdmin).includes(
      'Demo seedling starter kit',
    ),
  );
  trainingPreview.platform.products.push({
    id: 'test-listing',
    ventureId: 'demo-venture-green',
    ownerId: 'demo-founder',
    name: 'Fictional pending publication',
    description: 'Test that moderation alone does not publish this product.',
    price: 120,
    status: 'approved',
  });
  const listing = '/marketplace/product-test-listing';
  assert.ok(
    !render(listing, null, undefined, trainingPreview).includes('Fictional pending publication'),
  );
  assert.ok(
    render(
      '/dashboard/workspace?tab=products',
      'demo-founder',
      undefined,
      trainingPreview,
    ).includes('View product'),
  );
  assert.ok(
    !render('/dashboard/workspace?tab=payments&view=settings', 'demo-founder').includes(
      'Edit payment settings',
    ),
  );
  trainingPreview.platform.training.payments.push({
    id: 'test-payment',
    accountId: 'demo-founder',
    purpose: 'marketplace',
    targetId: 'test-listing',
    status: 'confirmed',
    amount: 1000,
    submittedAt: '2026-11-10T09:00:00Z',
  });
  assert.ok(
    render(listing, null, undefined, trainingPreview).includes('Fictional pending publication'),
  );
  const school = trainingPreview.platform.training.institutions.find(
    (row) => row.id === 'demo-high-school',
  )!;
  school.featured = true;
  school.story = 'An institution success story with only school-level results.';
  assert.ok(render('/', null, undefined, trainingPreview).includes(school.name));
  assert.ok(!render('/', null, undefined, trainingPreview).includes('Robin Kimani'));
  assert.ok(
    render(
      '/dashboard/workspace?tab=school&view=students&student=demo-student-a',
      'demo-school',
    ).includes('Professional profile draft'),
  );
  assert.ok(
    !render('/dashboard/workspace?tab=school', 'demo-university-staff').includes('Robin Kimani'),
  );
  assert.ok(render('/account', 'demo-guest').includes('Lakeside Demo University'));
  const teamPreview = structuredClone(trainingPreview);
  teamPreview.platform.ventures.push({
    ...teamPreview.platform.ventures[0]!,
    id: 'test-school-venture',
    ownerId: 'demo-school',
    groupId: 'demo-school-group',
    name: 'Class enterprise',
    status: 'approved',
  });
  teamPreview.platform.incubations.push({
    id: 'test-school-path',
    ownerId: 'demo-school',
    ventureId: 'test-school-venture',
    goal: 'Run a school enterprise.',
    mentorId: 'demo-mentor',
    status: 'active',
    milestones: [],
  });
  teamPreview.platform.training.stages.push({
    id: 'test-school-path:getting-started',
    incubationId: 'test-school-path',
    stage: 'getting-started',
    steps: [],
    reviewRequestedAt: now,
    meetingAt: now,
    meetingNote: 'Ready',
    examOpenedAt: now,
    attempts: ['demo-student-a', 'demo-student-b'].map((learnerId, i) => ({
      id: learnerId + '-attempt',
      learnerId,
      recordedBy: 'demo-school',
      submittedAt: now,
      answer: '',
      score: i === 0 ? 75 : 45,
      note: 'Offline assessment',
    })),
  });
  teamPreview.platform.training.stages.push({
    id: 'test-school-path:advanced',
    incubationId: 'test-school-path',
    stage: 'advanced',
    steps: [],
    reviewRequestedAt: '',
    meetingAt: '',
    meetingNote: '',
    examOpenedAt: now,
    attempts: [],
  });
  teamPreview.platform.training.credentials.push({
    id: 'test-issued',
    incubationId: 'test-school-path',
    learnerId: 'demo-student-a',
    kind: 'getting-started',
    issuedAt: now,
    issuedBy: 'demo-admin',
  });
  teamPreview.platform.products.push({
    id: 'school-toolkit',
    ventureId: 'test-school-venture',
    ownerId: 'demo-school',
    name: 'Classroom toolkit',
    description: 'Toolkit produced by school team members.',
    status: 'pending',
    price: 500,
  });
  teamPreview.platform.training.cohorts = [
    {
      id: 'term-one',
      institutionId: school.id,
      name: 'Term 1',
      startsOn: '2026-01-10',
      endsOn: '2026-04-10',
      incubationIds: ['test-school-path'],
    },
  ];
  assert.ok(
    render(
      '/dashboard/workspace?tab=member-results',
      'demo-school',
      undefined,
      teamPreview,
    ).includes('Term 1'),
  );
  const schoolPathway = render(
    '/dashboard/workspace?tab=incubation&path=test-school-path',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.ok(!schoolPathway.includes('Individual contributions'));
  assert.ok(schoolPathway.includes('Record marks'));
  assert.ok(!schoolPathway.includes('Jordan Otieno'));
  assert.ok(!schoolPathway.includes('Mentor meeting'));
  const schoolProduct = render(
    '/dashboard/workspace?tab=products&product=school-toolkit',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.ok(schoolProduct.includes('Classroom toolkit'));
  assert.ok(!schoolProduct.includes('Record paid listing'));
  assert.ok(
    !render('/dashboard/workspace?tab=approvals', 'demo-admin', undefined, teamPreview).includes(
      'Classroom toolkit',
    ),
  );
  const certs = render(
    '/dashboard/workspace?tab=member-results&cohort=term-one&view=certificates',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.ok(certs.includes('/certificates/test-issued'));
  assert.ok(certs.includes('Download HTML'));
  assert.ok(certs.includes('First Class'));
  assert.ok(certs.includes('Request certificate'));
  assert.ok(certs.includes('Completion'));
  const printedCertificate = render(
    '/certificates/test-issued',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.ok(printedCertificate.includes('First Class'));
  assert.ok(!certs.includes('pass rate'));
  const teamResults = render(
    '/dashboard/workspace?tab=member-results&cohort=all',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.match(
    teamResults,
    /<a(?=[^>]*href="\/dashboard\/workspace\?tab=member-results(?:&amp;cohort=all)?")(?=[^>]*aria-current="page")[^>]*>Results &amp; Certificates(?:<span[^>]*>[^<]*<\/span>)*<\/a>/,
  );
  assert.ok(teamResults.includes('Class enterprise'));
  assert.ok(teamResults.includes('View results'));
  assert.ok(teamResults.includes('Export results CSV'));
  assert.ok(teamResults.includes('Add result'));
  const schoolDirectory = render(
    '/dashboard/workspace?tab=school&view=assessments',
    'demo-school',
    undefined,
    teamPreview,
  );
  assert.ok(schoolDirectory.includes('Record marks'));
  assert.ok(!schoolDirectory.includes('workspace-page-intro'));
  const institutionalVentures = render(
    '/dashboard/workspace?tab=manage-ventures&view=institutions',
    'demo-admin',
    undefined,
    teamPreview,
  );
  assert.match(institutionalVentures, /Class enterprise[\s\S]*?Lakeview Demo High School/);
  const adminEvents = render('/dashboard/events', 'demo-admin');
  assert.ok(adminEvents.includes('Add event'));
  assert.ok(adminEvents.includes('Categories'));
  assert.ok(
    render('/dashboard/events?eventView=preview', 'demo-admin').includes('Event catalogue'),
  );
  const eventPreview = structuredClone(state);
  const year = new Date().getUTCFullYear() + 1;
  const privateEvent = {
    ...eventPreview.sessions[0]!,
    id: 'offline-draft-test',
    title: 'Private entrepreneurship drafting session',
    publication: 'draft' as const,
    startsAt: `${year}-03-12T09:00:00+03:00`,
    endsAt: `${year}-03-12T10:00:00+03:00`,
  };
  eventPreview.sessions.push(privateEvent);
  assert.ok(
    render('/dashboard/events', 'demo-admin', undefined, eventPreview).includes(privateEvent.title),
  );
  assert.ok(
    !render('/dashboard/events?eventView=preview', 'demo-admin', undefined, eventPreview).includes(
      privateEvent.title,
    ),
  );
  const eventDateUrl = `/events?date=${year}-03-12`;
  assert.ok(!render(eventDateUrl, null, undefined, eventPreview).includes(privateEvent.title));
  assert.ok(
    !render('/sessions/' + privateEvent.id, null, undefined, eventPreview).includes(
      privateEvent.title,
    ),
  );
  assert.ok(
    !render('/', null, <UpcomingEventsSection />, eventPreview).includes(privateEvent.title),
  );
  eventPreview.sessions[eventPreview.sessions.length - 1] = {
    ...privateEvent,
    publication: 'published',
  };
  eventPreview.sessions[eventPreview.sessions.length - 1]!.presenters = [
    {
      id: 'presenter-check',
      role: 'facilitator',
      name: 'Ruth Demo',
      profession: 'Enterprise Trainer',
      photo:
        'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWZkAAAAASUVORK5CYII=',
    },
  ];
  eventPreview.sessions[eventPreview.sessions.length - 1]!.hostIds = [];
  const publicEvent = render('/sessions/' + privateEvent.id, null, undefined, eventPreview);
  assert.ok(publicEvent.includes('Ruth Demo'));
  assert.ok(publicEvent.includes('Enterprise Trainer'));
  assert.ok(publicEvent.includes('event-presenter-avatar'));
  assert.ok(publicEvent.includes('data:image/png;base64,'));
  assert.ok(render(eventDateUrl, null, undefined, eventPreview).includes(privateEvent.title));
  assert.ok(
    render('/', null, <UpcomingEventsSection />, eventPreview).includes(privateEvent.title),
  );
  assert.ok(teamResults.includes('>45<'));
  assert.ok(teamResults.includes('Certificates'));
  assert.ok(
    !render(
      '/dashboard/workspace?tab=member-results',
      'demo-university-staff',
      undefined,
      teamPreview,
    ).includes('Class enterprise'),
  );
  assert.ok(render('/dashboard/workspace?tab=school', 'demo-school').includes('Agreements'));
  assert.ok(
    render('/dashboard/workspace?tab=member-results', 'demo-founder').includes(
      'This workspace is unavailable for your role',
    ),
  );
  for (const id of ['demo-editor', 'demo-admin']) {
    assert.ok(render('/dashboard/cms', id).includes('YERH CONTENT STUDIO'));
    count++;
  }
  for (const o of state.platform.opportunities) {
    assert.ok(render(`/opportunities/${o.slug}`).includes(o.title));
    count++;
  }
  assert.ok(
    render('/opportunities/demo-seed-grant', 'demo-guest').includes(
      'Apply for entrepreneur access',
    ),
  );
  assert.ok(
    !render('/dashboard/workspace?tab=applicants', 'demo-guest').includes('Opportunity applicants'),
  );
  for (const module of [
    'site',
    'terms',
    'media',
    'courses',
    'lessons',
    'topics',
    'faqs',
    'sessions',
    'opportunities',
    'community',
    'sidebar',
  ]) {
    assert.ok(
      render(
        '/preview',
        'demo-editor',
        <CmsPreview module={module} snapshot={snapshot} selected={0} />,
      ).length > 100,
    );
    count++;
  }
  assert.ok(
    render(
      '/editor',
      'demo-partner',
      <OpportunityForm
        ownerId="demo-partner"
        organiser="Demo"
        image={catalog.media.business}
        onSave={() => false}
      />,
    ).includes('External application'),
  );
  assert.ok(
    render(
      '/milestone',
      'demo-mentor',
      <MilestoneEditor
        incubationId="test"
        milestone={{
          id: 'one',
          title: 'Customer interviews',
          note: 'Review the interview evidence.',
          validated: false,
        }}
        onSave={() => false}
      />,
    ).includes('Edit milestone: Customer interviews'),
  );
  // Archiving retains an editorial record for restoration but removes it from public catalogues.
  const archived = structuredClone(snapshot);
  archived.catalog.items[0]!.status = 'archived';
  const changed = structuredClone(state);
  changed.platform.cmsReleases.push({
    id: 'one',
    revision: 1,
    actorId: 'demo-editor',
    title: 'Archive',
    snapshot: archived,
    createdAt: '2026-11-10T09:00:00Z',
  });
  changed.platform.cmsRevision = 1;
  function CatalogProbe() {
    const c = useCatalog();
    return (
      <p>
        {c.items.some((i) => i.id === archived.catalog.items[0]!.id) ? 'VISIBLE' : 'HIDDEN'}:
        {c.items.filter((i) => i.id === 'demo-venture-green').length}
      </p>
    );
  }
  assert.ok(
    render(
      '/probe',
      null,
      <DemoCatalogOverlay>
        <CatalogProbe />
      </DemoCatalogOverlay>,
      changed,
    ).includes('HIDDEN:1'),
  );
  assert.equal(createCmsSnapshot(catalog, changed).catalog.items[0]?.status, 'archived');

  // Standalone Careers role pages render perks, application process, dedicated forms, and no tab bar
  for (const [careerPath, expectedTitle] of [
    ['/careers/institutions', 'Register Institution'],
    ['/careers/mentorships', 'Mentorships'],
    ['/careers/partnerships', 'Partnerships'],
    ['/careers/invest', 'Invest'],
  ] as const) {
    const careerHtml = render(careerPath);
    assert.ok(careerHtml.includes(expectedTitle), careerPath);
    assert.ok(careerHtml.includes('careers-perks-grid'), careerPath);
    assert.ok(careerHtml.includes('careers-process-grid'), careerPath);
    assert.ok(!careerHtml.includes('careers-nav-tabs'), careerPath);
    if (careerPath === '/careers/invest') {
      assert.ok(!careerHtml.includes('Invest with Us'), 'Renamed Invest with Us -> Invest');
    }
    count++;
  }

  // Homepage Publications section, Publications Hub, and same-page DocumentPreviewer
  const pubCatalog = structuredClone(catalog);
  pubCatalog.homepage.publicationsTitle = 'Research & Briefs';
  pubCatalog.homepage.publicationsSubtitle = 'Curated youth enterprise reports.';
  const samplePub = pubCatalog.items.find((i) => i.kind === 'publication');
  assert.ok(samplePub);
  samplePub.downloads = [
    {
      label: 'Impact Report 2026 (PDF)',
      href: '/api/v1/cms/media/550e8400-e29b-41d4-a716-446655440000',
      availableLocally: true,
      mimeType: 'application/pdf',
      fileName: 'impact-2026.pdf',
      sizeBytes: 245760,
      mediaUuid: '550e8400-e29b-41d4-a716-446655440000',
    },
    {
      label: 'Policy Brief (DOCX)',
      href: '/api/v1/cms/media/550e8400-e29b-41d4-a716-446655440001',
      availableLocally: true,
      mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
      fileName: 'brief.docx',
      sizeBytes: 51200,
      mediaUuid: '550e8400-e29b-41d4-a716-446655440001',
    },
  ];
  pubCatalog.homepage.featuredPublications = [samplePub.id];

  const updatesHtml = renderToStaticMarkup(
    <ContentContext.Provider value={pubCatalog}>
      <MemoryRouter initialEntries={['/']}>
        <UpdatesSection />
      </MemoryRouter>
    </ContentContext.Provider>,
  );
  assert.ok(updatesHtml.includes('Research &amp; Briefs'));
  assert.ok(updatesHtml.includes('Curated youth enterprise reports.'));
  assert.ok(updatesHtml.includes('Read &amp; Preview'));
  assert.ok(updatesHtml.includes('2 docs'));

  const publicationsHubHtml = renderToStaticMarkup(
    <ContentContext.Provider value={pubCatalog}>
      <MemoryRouter initialEntries={['/publications']}>
        <PublicationsPage />
      </MemoryRouter>
    </ContentContext.Provider>,
  );
  assert.ok(publicationsHubHtml.includes('Research &amp; Briefs'));
  assert.ok(publicationsHubHtml.includes(samplePub.title));
  assert.ok(publicationsHubHtml.includes('card-doc-pill'));

  const previewerHtml = renderToStaticMarkup(
    <DocumentPreviewer downloads={samplePub.downloads} title={samplePub.title} />,
  );
  assert.ok(previewerHtml.includes('doc-preview-iframe'));
  assert.ok(
    previewerHtml.includes('/api/v1/cms/media/550e8400-e29b-41d4-a716-446655440000?download=1'),
  );
  assert.ok(previewerHtml.includes('doc-preview-tabs'));
  assert.ok(previewerHtml.includes('Impact Report 2026 (PDF)'));
  assert.ok(previewerHtml.includes('Policy Brief (DOCX)'));
  count += 3;

  return count;
}
