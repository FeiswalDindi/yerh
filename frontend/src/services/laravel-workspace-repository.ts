import type { CohortStatus, CohortTermCode } from '../domain/cohorts';
import type { InstitutionChoice, InstitutionKind } from './laravel-identity-repository';
import { apiUrl, laravelRequest } from './laravel-api';

export interface InstitutionOnboardingApplication {
  id: number;
  institution_name: string;
  kind: InstitutionKind;
  contact_name: string;
  contact_email: string;
  contact_phone: string;
  website: string | null;
  allowed_domains: string[];
  preferred_subdomain?: string | null;
  school_invitation_id?: number | null;
  agreement_reference: string | null;
  has_document: boolean;
  agreement_name: string | null;
  notes: string | null;
  status: 'pending' | 'approved' | 'rejected';
  decision_note: string | null;
  institution_id: number | null;
  institution_slug: string | null;
  created_at: string;
}

export interface SchoolInvitationRecord {
  id: number;
  school_name: string;
  kind: 'primary-school' | 'high-school';
  email: string;
  contact_name: string | null;
  contact_phone: string | null;
  preferred_subdomain: string | null;
  proposed_portal_url: string | null;
  note: string | null;
  status: 'pending' | 'accepted' | 'expired' | 'revoked';
  expires_at: string;
  accepted_at: string | null;
  revoked_at: string | null;
  application_id: number | null;
  application_status: string | null;
  institution_id: number | null;
  institution_slug: string | null;
  iomad_hostname: string | null;
  invited_by_name: string | null;
  created_at: string;
}

export interface SchoolInvitationPreview {
  school_name: string;
  kind: 'primary-school' | 'high-school';
  email: string;
  contact_name: string | null;
  contact_phone: string | null;
  preferred_subdomain: string | null;
  note: string | null;
  iomad_base_domain: string;
  valid: boolean;
  expired: boolean;
  accepted: boolean;
  revoked: boolean;
}

export interface IomadConfig {
  configured: boolean;
  sso_enabled?: boolean;
  site_url: string;
  base_domain: string;
  scheme: string;
  port: string;
}

export interface IomadProvisionResult {
  provisioned: boolean;
  status?: string;
  iomad_company_id?: number;
  iomad_shortname?: string;
  iomad_subdomain: string;
  iomad_hostname: string;
  portal_url: string;
  iomad_status: string;
  principal_name: string;
  principal_email: string;
  principal_phone: string;
  principal_iomad_user_id?: number;
  principal_iomad_username?: string;
  temporary_password?: string | null;
  principal_created?: boolean;
  welcome_email_sent?: boolean;
}

export interface CareerApplication {
  id: number;
  track: 'partnership' | 'mentorship' | 'investor';
  applicant_name: string;
  applicant_email: string;
  applicant_phone: string;
  organization: string | null;
  website: string | null;
  linkedin_url: string | null;
  focus_area: string | null;
  message: string;
  user_id: number | null;
  matched_user_id: number | null;
  matched_user_role: string | null;
  can_promote: boolean;
  requires_invite?: boolean;
  status: 'pending' | 'approved' | 'rejected';
  decision_note: string | null;
  reviewer_name: string | null;
  reviewed_at: string | null;
  created_at: string;
}

export type InvestorInterestType = 'funding' | 'grant' | 'partnership' | 'mentorship';
export type InvestorInterestStatus = 'submitted' | 'reviewed' | 'connected' | 'declined';

export interface InvestorDealFlowVenture {
  id: number;
  name: string;
  sector: string;
  location: string;
  description: string;
  institution: string;
  institution_kind: string;
  cohort_name: string | null;
  cohort_term: CohortTermCode | null;
  stage_status: 'graduated' | 'incubating' | 'approved';
  moodle_progress: number | null;
  graduated_at: string | null;
  products: { id: number; slug: string; name: string; price: number }[];
  my_interest: {
    id: number;
    interest_type: InvestorInterestType;
    ticket_range: string | null;
    status: InvestorInterestStatus;
    admin_notes: string | null;
    created_at: string;
  } | null;
}

export interface AdminInvestorInterest {
  id: number;
  interest_type: InvestorInterestType;
  ticket_range: string | null;
  message: string;
  status: InvestorInterestStatus;
  admin_notes: string | null;
  created_at: string;
  investor_name: string;
  investor_email: string;
  venture_id: number;
  venture_name: string;
  sector: string;
  institution_name: string;
}

export interface ContactMessage {
  id: number;
  name: string;
  email: string;
  topic: string;
  message: string;
  status: 'new' | 'read' | 'resolved';
  admin_notes: string | null;
  handler_name: string | null;
  handled_at: string | null;
  reply_count?: number;
  replied_at?: string | null;
  created_at: string;
}

export interface AffiliationApplication {
  id: number;
  applicant: string;
  applicant_email?: string;
  institution: string;
  institution_slug?: string;
  status: 'pending' | 'approved' | 'rejected' | 'withdrawn';
  location: string;
  details: string;
  has_document?: boolean;
  document_name?: string | null;
  decision_note: string | null;
}

export type VentureInput = {
  name: string;
  sector: string;
  location: string;
  description: string;
  cohort_id?: number;
  proposal_document?: File | null;
};
export interface Venture extends Omit<VentureInput, 'cohort_id' | 'proposal_document'> {
  id: number;
  institution_id?: number;
  institution: string;
  institution_slug?: string;
  cohort_id?: number | null;
  cohort_name?: string | null;
  cohort_term?: CohortTermCode | null;
  cohort_status?: CohortStatus | null;
  cohort_starts_on?: string | null;
  cohort_ends_on?: string | null;
  has_proposal_document?: boolean;
  proposal_document_name?: string | null;
  owner: string;
  status: 'pending' | 'approved' | 'rejected';
  decision_note: string | null;
  review_version: number;
  platform_hold: boolean | number;
}

export type DemographicsGeoMetric = 'members' | 'entrepreneurs' | 'ventures' | 'graduated';

export interface DemographicsGeoArea {
  name: string;
  sub_county?: string | null;
  count: number;
  members: number;
  entrepreneurs: number;
  ventures: number;
  graduated: number;
  genders: Record<string, number>;
  age_ranges: Record<string, number>;
  sectors: { name: string; count: number }[];
  constituencies?: { name: string; count: number }[];
}

export interface DemographicsGeoCounty {
  code: number;
  name: string;
  slug: string;
  region: string;
  count: number;
  members: number;
  entrepreneurs: number;
  ventures: number;
  graduated: number;
  sub_counties: DemographicsGeoArea[];
  constituencies: DemographicsGeoArea[];
  sectors: { name: string; count: number }[];
  genders: Record<string, number>;
  age_ranges: Record<string, number>;
  roles: Record<string, number>;
}

export interface DemographicsGeoResponse {
  metric: DemographicsGeoMetric;
  summary: {
    total_matched: number;
    mapped_kenya: number;
    unmapped: number;
    counties_covered: number;
    max_county_count: number;
    top_county: { code: number; name: string; count: number } | null;
    genders: Record<string, number>;
    age_ranges: Record<string, number>;
    sectors: { name: string; count: number }[];
    roles: Record<string, number>;
  };
  counties: DemographicsGeoCounty[];
  filter_options: {
    sectors: string[];
    institutions: { id: number; name: string; kind: string }[];
    cohorts: { id: number; name: string; institution_id: number; institution_name: string }[];
  };
}

export interface InstitutionCohort {
  id: number;
  institution_id: number;
  institution_name?: string | null;
  institution_slug?: string | null;
  institution_kind?: 'university' | 'hub' | string | null;
  name: string;
  term_code: CohortTermCode;
  starts_on: string;
  ends_on: string;
  application_opens_at: string | null;
  application_closes_at: string | null;
  capacity: number | null;
  status: CohortStatus;
  description: string | null;
  moodle_group_id?: number | null;
  accepting_submissions: boolean;
  intake_reason: string | null;
  ventures_count: number;
  active_ventures_count: number;
  approved_ventures_count: number;
  pending_ventures_count: number;
  rejected_ventures_count: number;
  spots_remaining: number | null;
  pathways_count: number;
  graduated_count: number;
  created_at?: string;
}

export interface FounderCohortOption {
  id: number;
  name: string;
  term_code: CohortTermCode;
  starts_on: string;
  ends_on: string;
  application_opens_at: string | null;
  application_closes_at: string | null;
  capacity: number | null;
  active_ventures_count: number;
  spots_remaining: number | null;
  status: CohortStatus;
  description: string | null;
  accepting_submissions: boolean;
  intake_reason: string | null;
  already_submitted: boolean;
  existing_venture_id: number | null;
  existing_venture_name: string | null;
  existing_venture_status: Venture['status'] | null;
}

export interface FounderCohortsSummary {
  institution: {
    id: number;
    name: string;
    slug: string;
    kind: 'university' | 'hub';
  } | null;
  cohorts: FounderCohortOption[];
  open_cohorts_count: number;
  eligible_cohorts_count: number;
  on_waitlist: boolean;
}

export interface InstitutionRecord extends InstitutionChoice {
  status: string;
  agreement_reference: string | null;
  allowed_domains?: string[];
  contact_email?: string | null;
  contact_phone?: string | null;
  administrator: string | null;
  agreements: number;
  staff_count?: number;
  students_count?: number;
  ventures_count?: number;
  results_count?: number;
  iomad_company_id?: number | null;
  iomad_shortname?: string | null;
  iomad_subdomain?: string | null;
  iomad_hostname?: string | null;
  iomad_portal_url?: string | null;
  iomad_status?: 'not_provisioned' | 'provisioned' | 'suspended' | 'error' | null;
  iomad_provisioned_at?: string | null;
  iomad_last_error?: string | null;
  principal_name?: string | null;
  principal_email?: string | null;
  principal_phone?: string | null;
  principal_iomad_user_id?: number | null;
  principal_iomad_username?: string | null;
}

export interface InstitutionPortalData {
  access: 'view' | 'manage';
  can_invite?: boolean;
  agreement: string | null;
  paths: {
    id: number;
    venture_id: number;
    graduated_at: string | null;
    moodle_progress?: number | null;
    moodle_score?: number | null;
    moodle_completed_at?: string | null;
  }[];
  stages: {
    path_id: number;
    stage: string;
    score?: number | null;
    passed?: boolean | number | null;
    graded_at: string | null;
  }[];
  payments: { path_id: number; purpose: string; status: string }[];
  credentials: { path_id: number; kind: string; issued_at: string }[];
  members: { id: number; name: string; location: string; created_at: string }[];
  applications?: {
    id: number;
    status: 'pending' | 'approved' | 'rejected' | 'withdrawn';
    location: string;
    details: string;
    has_document?: boolean;
    document_name?: string | null;
    decision_note: string | null;
    applicant: string;
    applicant_email: string;
  }[];
  ventures: {
    id: number;
    owner_id: number;
    cohort_id?: number | null;
    cohort_name?: string | null;
    cohort_term?: CohortTermCode | null;
    cohort_status?: CohortStatus | null;
    name: string;
    sector: string;
    status: Venture['status'];
  }[];
  cohorts?: {
    id: number;
    name: string;
    term_code: CohortTermCode;
    starts_on: string;
    ends_on: string;
    application_opens_at: string | null;
    application_closes_at: string | null;
    capacity: number | null;
    status: CohortStatus;
    description: string | null;
  }[];
  invitations: {
    id: number;
    name: string;
    email: string;
    expires_at: string;
    accepted_at: string | null;
    revoked_at: string | null;
  }[];
}

async function get<T>(path: string, signal?: AbortSignal) {
  return (await laravelRequest<{ data: T }>('/workspace/' + path, { signal })).data;
}

function post(path: string, data?: object, method = 'POST') {
  return laravelRequest('/workspace/' + path, { method, data });
}

const institutionPath = (slug: string) => 'institutions/' + encodeURIComponent(slug);

export type WorkspaceSummary = {
  metrics: Record<string, number>;
  portals: Record<string, Record<string, number>>;
};
export const laravelWorkspace = {
  activity: (signal?: AbortSignal, institution?: string) =>
    get<{ id: number; actor: string | null; action: string; target: string; created_at: string }[]>(
      'activity' + (institution ? '?' + new URLSearchParams({ institution }) : ''),
      signal,
    ),
  summary: (signal?: AbortSignal) => get<WorkspaceSummary>('summary', signal),
  updateAccess: (id: number, role: string, suspended: boolean) =>
    post('users/' + id, { role, suspended }, 'PATCH'),
  exportUsers: (data: { scope: 'all' } | { scope: 'filtered'; user_ids: number[] }) =>
    laravelRequest<Blob>('/workspace/users/export', { method: 'POST', responseType: 'blob', data }),
  users: (signal?: AbortSignal) =>
    get<
      {
        id: number;
        name: string;
        first_name?: string | null;
        last_name?: string | null;
        email: string;
        role: import('../domain/roles').Role;
        location?: string | null;
        gender?: string | null;
        age_range?: string | null;
        email_verified_at: string | null;
        suspended_at: string | null;
        google_connected?: boolean;
        has_password?: boolean;
        moodle_linked?: boolean;
        institution_id?: number | null;
        institution_name?: string | null;
        venture_count?: number;
        venture_status?: string;
        incubation_status?: string;
        created_at?: string | null;
      }[]
    >('users', signal),
  applications: (signal?: AbortSignal, institution?: string) =>
    get<AffiliationApplication[]>(
      'applications' + (institution ? '?' + new URLSearchParams({ institution }) : ''),
      signal,
    ),
  apply: (
    data: FormData | { institution: string; location: string; details?: string; consent: boolean },
  ) =>
    post('applications', data) as Promise<{
      data: { id: number | null; auto_approved?: boolean; institution?: string };
    }>,
  applicationDocumentUrl: (id: number) => apiUrl(`/workspace/applications/${id}/document`),
  ventures: (signal?: AbortSignal) => get<Venture[]>('ventures', signal),
  myCohorts: (signal?: AbortSignal) => get<FounderCohortsSummary>('my-cohorts', signal),
  allCohorts: (signal?: AbortSignal) => get<InstitutionCohort[]>('cohorts', signal),
  ventureExceptions: (signal?: AbortSignal) => get<Venture[]>('ventures?exceptions=1', signal),
  institutionVentures: (signal?: AbortSignal) =>
    get<
      {
        id: number;
        name: string;
        description: string;
        sector: string;
        institution: string;
        slug: string;
        cohort: string;
        cohort_id: number;
      }[]
    >('institution-ventures', signal),
  setVentureStatus: (venture: Venture, decision: string, note: string, platform_hold?: boolean) =>
    post('ventures/' + venture.id + '/review', {
      decision,
      note,
      expected_status: venture.status,
      review_version: venture.review_version,
      platform_hold,
    }),
  saveVenture: (data: VentureInput | FormData, id?: number) => {
    if (data instanceof FormData) {
      return post(id === undefined ? 'ventures' : 'ventures/' + id, data, 'POST');
    }
    if (data.proposal_document && data.proposal_document.size > 0) {
      const form = new FormData();
      form.append('name', data.name);
      form.append('sector', data.sector);
      form.append('location', data.location);
      form.append('description', data.description);
      if (data.cohort_id !== undefined) form.append('cohort_id', String(data.cohort_id));
      form.append('proposal_document', data.proposal_document);
      return post(id === undefined ? 'ventures' : 'ventures/' + id, form, 'POST');
    }
    const { proposal_document: _unused, ...payload } = data;
    void _unused;
    return id === undefined ? post('ventures', payload) : post('ventures/' + id, payload, 'PATCH');
  },
  ventureProposalUrl: (id: number) => apiUrl(`/workspace/ventures/${id}/proposal`),
  demographicsGeo: (
    params: {
      metric?: DemographicsGeoMetric;
      sector?: string;
      gender?: string;
      age_range?: string;
      role?: string;
      institution_id?: string;
      cohort_id?: string;
    },
    signal?: AbortSignal,
  ) => {
    const query = new URLSearchParams();
    for (const [key, val] of Object.entries(params)) {
      if (val) query.set(key, val);
    }
    const qs = query.toString();
    return get<DemographicsGeoResponse>('demographics/geo' + (qs ? `?${qs}` : ''), signal);
  },
  review: (kind: 'applications' | 'ventures', id: number, decision: string, note: string) =>
    post(`${kind}/${id}/review`, { decision, note }),
  institutions: (signal?: AbortSignal) => get<InstitutionRecord[]>('institutions', signal),
  addInstitution: (data: {
    name: string;
    kind: string;
    allowed_domains?: string[];
    agreement_reference?: string;
    contact_email?: string;
    contact_phone?: string;
    iomad_subdomain?: string;
    principal_name?: string;
    principal_email?: string;
    principal_phone?: string;
  }) => post('institutions', data),
  activate: (slug: string) => post(institutionPath(slug) + '/activate', {}),
  deactivate: (slug: string) => post(institutionPath(slug) + '/deactivate', {}),
  renameInstitution: (slug: string, name: string) => post(institutionPath(slug), { name }, 'PATCH'),
  updateInstitution: (
    slug: string,
    data: {
      name?: string;
      allowed_domains?: string[];
      agreement_reference?: string | null;
      contact_email?: string | null;
      contact_phone?: string | null;
      status?: string;
      iomad_subdomain?: string | null;
      principal_name?: string | null;
      principal_email?: string | null;
      principal_phone?: string | null;
    },
  ) => post(institutionPath(slug), data, 'PATCH'),
  iomadConfig: (signal?: AbortSignal) => get<IomadConfig>('iomad/config', signal),
  iomadApiLaunchUrl: (params?: {
    slug?: string | null;
    company_id?: number | string | null;
    dest?: string | null;
    format?: 'json';
  }) => {
    const query = new URLSearchParams();
    if (params?.slug) query.set('slug', params.slug);
    if (params?.company_id) query.set('company_id', String(params.company_id));
    if (params?.dest) query.set('dest', params.dest);
    if (params?.format) query.set('format', params.format);
    const qs = query.toString();
    return apiUrl('/workspace/iomad/launch' + (qs ? `?${qs}` : ''));
  },
  iomadLaunchUrl: (params?: {
    slug?: string | null;
    company_id?: number | string | null;
    dest?: string | null;
  }) => {
    const query = new URLSearchParams();
    if (params?.slug) query.set('slug', params.slug);
    if (params?.company_id) query.set('company_id', String(params.company_id));
    if (params?.dest) query.set('dest', params.dest);
    const qs = query.toString();
    return '/iomad/launch' + (qs ? `?${qs}` : '');
  },
  schoolInvitations: (signal?: AbortSignal) =>
    get<SchoolInvitationRecord[]>('school-invitations', signal),
  sendSchoolInvitation: (data: {
    school_name: string;
    kind: 'primary-school' | 'high-school';
    email: string;
    contact_name?: string;
    contact_phone?: string;
    preferred_subdomain?: string;
    note?: string;
  }) =>
    post('school-invitations', data) as Promise<{
      data: {
        id: number;
        invite_url: string;
        preferred_subdomain: string;
        proposed_portal_url: string;
      };
    }>,
  revokeSchoolInvitation: (id: number) => post(`school-invitations/${id}/revoke`, {}),
  previewSchoolInvitation: (token: string, signal?: AbortSignal) =>
    laravelRequest<{ data: SchoolInvitationPreview }>(
      `/schools/invitations/${encodeURIComponent(token)}`,
      { signal },
    ).then((res) => res.data),
  acceptSchoolInvitation: (token: string, data: FormData) =>
    laravelRequest<{
      data: { application_id: number; status: string; preferred_subdomain: string };
    }>(`/schools/invitations/${encodeURIComponent(token)}/accept`, {
      method: 'POST',
      data,
    }),
  provisionSchoolIomad: (
    slug: string,
    data: {
      principal_name: string;
      principal_email: string;
      principal_phone: string;
      subdomain?: string;
      provision?: boolean;
      send_welcome_email?: boolean;
      reset_password?: boolean;
    },
  ) =>
    post(institutionPath(slug) + '/iomad-provision', data) as Promise<{
      data: IomadProvisionResult;
    }>,
  staff: (slug: string, signal?: AbortSignal) =>
    get<{ id: number; name: string; access: string; suspended_at: string | null }[]>(
      institutionPath(slug) + '/staff',
      signal,
    ),
  staffCandidates: (slug: string, q: string, signal?: AbortSignal) =>
    get<{ id: number; name: string }[]>(
      institutionPath(slug) + '/staff-candidates?' + new URLSearchParams({ q }),
      signal,
    ),
  assignStaff: (slug: string, user_id: number, access: string) =>
    post(institutionPath(slug) + '/staff', { user_id, access }),
  removeStaff: (slug: string, userId: number) =>
    post(institutionPath(slug) + '/staff/' + userId, undefined, 'DELETE'),
  institution: (slug: string, signal?: AbortSignal) =>
    get<InstitutionPortalData>(institutionPath(slug) + '/members', signal),
  submitInstitutionOnboarding: (data: FormData) =>
    laravelRequest<{ data: { id: number; status: string } }>('/institutions/apply', {
      method: 'POST',
      data,
    }),
  institutionApplications: (signal?: AbortSignal) =>
    get<InstitutionOnboardingApplication[]>('institution-applications', signal),
  institutionApplicationDocumentUrl: (id: number) =>
    apiUrl(`/workspace/institution-applications/${id}/document`),
  reviewInstitutionApplication: (
    id: number,
    decision: 'approved' | 'rejected',
    note: string,
    activate = true,
    options?: { provision_iomad?: boolean; subdomain?: string },
  ) =>
    post(`institution-applications/${id}/review`, {
      decision,
      note: note || null,
      activate,
      ...(options?.provision_iomad !== undefined
        ? { provision_iomad: options.provision_iomad }
        : {}),
      ...(options?.subdomain ? { subdomain: options.subdomain } : {}),
    }) as Promise<{
      data: {
        status: string;
        institution_slug: string | null;
        iomad_provisioned?: boolean;
        iomad_portal_url?: string | null;
        iomad_error?: string | null;
        temporary_password?: string | null;
      };
    }>,
  submitContactMessage: (data: { name: string; email: string; topic: string; message: string }) =>
    laravelRequest<{ data: { id: number } }>('/contact', {
      method: 'POST',
      data,
    }),
  submitCareerApplication: (data: {
    track: 'partnership' | 'mentorship' | 'investor';
    applicant_name: string;
    applicant_email: string;
    applicant_phone: string;
    organization?: string;
    website?: string;
    linkedin_url?: string;
    focus_area?: string;
    message: string;
  }) =>
    laravelRequest<{ data: { id: number; track: string; status: string } }>('/careers/apply', {
      method: 'POST',
      data,
    }),
  careerApplications: (signal?: AbortSignal) =>
    get<CareerApplication[]>('career-applications', signal),
  reviewCareerApplication: (
    id: number,
    decision: 'approved' | 'rejected',
    note: string,
    promote_account = false,
  ) =>
    post(`career-applications/${id}/review`, {
      decision,
      note: note || null,
      promote_account,
    }),
  contactMessages: (signal?: AbortSignal) => get<ContactMessage[]>('contact-messages', signal),
  updateContactMessage: (id: number, status: ContactMessage['status'], admin_notes?: string) =>
    post(
      `contact-messages/${id}`,
      { status, admin_notes: admin_notes?.trim() ? admin_notes.trim() : null },
      'PATCH',
    ),
  investorDealFlow: (signal?: AbortSignal) =>
    get<InvestorDealFlowVenture[]>('investor/deal-flow', signal),
  expressInvestorInterest: (data: {
    venture_id: number;
    interest_type: InvestorInterestType;
    ticket_range?: string;
    message: string;
  }) => post('investor/interest', data),
  adminInvestorInterests: (signal?: AbortSignal) =>
    get<AdminInvestorInterest[]>('investor/interests', signal),
  reviewInvestorInterest: (
    id: number,
    status: 'reviewed' | 'connected' | 'declined',
    admin_notes?: string,
  ) =>
    post(
      `investor/interests/${id}`,
      { status, admin_notes: admin_notes?.trim() ? admin_notes.trim() : null },
      'PATCH',
    ),
};
