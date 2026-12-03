import { apiUrl, laravelRequest } from './laravel-api';
import type { ContentDownload } from '../domain/content';

export type Presenter = {
  name: string;
  profession: string;
  role: 'host' | 'facilitator';
  photo?: string;
};
export type EventCategory = { id: number; name: string };
export type EventRecord = {
  id: number;
  slug: string;
  title: string;
  summary: string;
  venue: string;
  venue_type: 'physical' | 'virtual';
  meeting_link?: string | null;
  has_meeting_link?: boolean;
  category: string;
  category_id: number;
  starts_at: string;
  ends_at: string;
  deadline: string | null;
  capacity: number | null;
  bookings: number;
  presenters: Presenter[];
  organizer_id?: number | null;
  organizer_name?: string | null;
  review_notes?: string | null;
  status: 'draft' | 'pending_review' | 'published' | 'rejected';
  archived: boolean;
  booked?: boolean;
};
export type EventAttendee = {
  id: number;
  user_id: number;
  name: string;
  email: string;
  location: string | null;
  booked_at: string;
};
export type EventFeed = { events: EventRecord[]; categories: EventCategory[] };

export type OpportunityPlacement = 'opportunities' | 'homepage' | 'homepage_sidebar' | 'incubation';

export type OpportunityApplicationMode = 'external' | 'internal';

export type OpportunityEligibilityAudience = 'public' | 'all_verified' | 'approved_ventures';

export type OpportunityRecord = {
  id: number;
  slug: string;
  title: string;
  category: string;
  award_value?: string | null;
  sector: string;
  organiser: string;
  organizer_id?: number | null;
  organizer_name?: string | null;
  mode?: 'online' | 'in_person' | 'hybrid' | null;
  location?: string | null;
  summary?: string | null;
  description: string;
  body_html?: string | null;
  benefits?: string | null;
  benefits_html?: string | null;
  eligibility?: string | null;
  eligibility_html?: string | null;
  opens_at: string | null;
  deadline: string | null;
  application_mode: OpportunityApplicationMode;
  eligibility_audience?: OpportunityEligibilityAudience;
  has_external_url?: boolean;
  can_access_external_url?: boolean;
  external_url: string | null;
  image?: string | null;
  documents?: ContentDownload[];
  placements: OpportunityPlacement[];
  featured: boolean;
  status: 'draft' | 'pending_review' | 'published' | 'rejected' | 'closed';
  review_notes?: string | null;
  open: boolean;
  is_preview?: boolean;
  card_clicks?: number;
  apply_clicks?: number;
  submissions_count?: number;
  existing_application?: {
    id: number;
    status: string;
    venture_id: number | null;
    venture: string;
    created_at: string;
  } | null;
  related?: OpportunityRecord[];
};

export type OpportunityAnalyticsSummary = {
  total_opportunities: number;
  published_opportunities: number;
  total_card_clicks: number;
  total_apply_clicks: number;
  total_submissions: number;
  click_to_apply_rate: number;
  top_sector: string | null;
};

export type OpportunityAnalyticsRow = {
  id: number;
  slug: string;
  title: string;
  organiser: string;
  category: string;
  sector: string;
  status: 'draft' | 'pending_review' | 'published' | 'rejected' | 'closed';
  featured: boolean;
  deadline: string | null;
  card_clicks: number;
  apply_clicks: number;
  submissions: number;
  apply_rate: number;
};

export type OpportunitySectorMetric = {
  sector: string;
  opportunities_count: number;
  card_clicks: number;
  apply_clicks: number;
  submissions: number;
  apply_rate: number;
  traction_share_pct: number;
};

export type OpportunityAnalyticsPayload = {
  summary: OpportunityAnalyticsSummary;
  by_opportunity: OpportunityAnalyticsRow[];
  by_sector: OpportunitySectorMetric[];
  available_sectors: string[];
  available_categories: string[];
};

export type OpportunityAnalyticsQuery = {
  from?: string;
  to?: string;
  sector?: string;
  category?: string;
};

export type ApplicationRecord = {
  id: number;
  slug: string;
  opportunity: string;
  applicant: string;
  applicant_role?: string;
  venture: string;
  motivation: string;
  has_attachment?: boolean;
  attachment_name?: string | null;
  status: 'submitted' | 'shortlisted' | 'accepted' | 'rejected' | 'withdrawn';
  review_notes: string | null;
};

async function read<T>(path: string, signal?: AbortSignal) {
  return (await laravelRequest<{ data: T }>('/engagement' + path, { signal })).data;
}
function write<T = unknown>(path: string, data?: object, method = 'POST', keepalive = false) {
  return laravelRequest<{ data: T }>('/engagement' + path, { method, data, keepalive });
}
const item = (resource: string, id?: number) =>
  '/manage/' + resource + (id === undefined ? '' : '/' + id);

function analyticsQueryString(params?: OpportunityAnalyticsQuery): string {
  if (!params) return '';
  const qs = new URLSearchParams();
  if (params.from) qs.set('from', params.from);
  if (params.to) qs.set('to', params.to);
  if (params.sector) qs.set('sector', params.sector);
  if (params.category) qs.set('category', params.category);
  const built = qs.toString();
  return built ? `?${built}` : '';
}

export const engagementRepository = {
  events: (signal?: AbortSignal) => read<EventFeed>('/events', signal),
  manageEvents: (signal?: AbortSignal) => read<EventFeed>('/manage/events', signal),
  event: (slug: string, signal?: AbortSignal) =>
    read<EventRecord>('/events/' + encodeURIComponent(slug), signal),
  saveEvent: (data: object, id?: number) => write(item('events', id), data, id ? 'PATCH' : 'POST'),
  reviewEvent: (id: number, decision: 'published' | 'rejected', note?: string) =>
    write(item('events', id) + '/review', { decision, note }),
  eventAttendees: (id: number, signal?: AbortSignal) =>
    read<EventAttendee[]>(item('events', id) + '/attendees', signal),
  saveCategory: (name: string, id?: number) =>
    write(item('event-categories', id), { name }, id ? 'PATCH' : 'POST'),
  reserve: (slug: string, cancel = false) =>
    write(
      '/events/' + encodeURIComponent(slug) + '/booking',
      undefined,
      cancel ? 'DELETE' : 'POST',
    ),
  opportunities: (signal?: AbortSignal) => read<OpportunityRecord[]>('/opportunities', signal),
  opportunitiesByPlacement: (placement: OpportunityPlacement, signal?: AbortSignal) =>
    read<OpportunityRecord[]>('/opportunities?placement=' + encodeURIComponent(placement), signal),
  manageOpportunities: (signal?: AbortSignal) =>
    read<OpportunityRecord[]>('/manage/opportunities', signal),
  opportunity: (slug: string, signal?: AbortSignal) =>
    read<OpportunityRecord>('/opportunities/' + encodeURIComponent(slug), signal),
  trackOpportunity: (slug: string, eventType: 'card_click' | 'apply_click') =>
    write(
      '/opportunities/' + encodeURIComponent(slug) + '/track',
      { event_type: eventType },
      'POST',
      true,
    ).catch(() => undefined),
  opportunityAnalytics: (params?: OpportunityAnalyticsQuery, signal?: AbortSignal) =>
    read<OpportunityAnalyticsPayload>(
      '/manage/opportunities/analytics' + analyticsQueryString(params),
      signal,
    ),
  opportunityAnalyticsExportUrl: (
    scope: 'opportunities' | 'sectors',
    params?: OpportunityAnalyticsQuery,
  ) => {
    const qs = new URLSearchParams();
    qs.set('scope', scope);
    if (params?.from) qs.set('from', params.from);
    if (params?.to) qs.set('to', params.to);
    if (params?.sector) qs.set('sector', params.sector);
    if (params?.category) qs.set('category', params.category);
    return apiUrl(`/engagement/manage/opportunities/analytics/export?${qs.toString()}`);
  },
  saveOpportunity: async (data: object, id?: number) =>
    (await write<{ id: number }>(item('opportunities', id), data, id ? 'PATCH' : 'POST')).data,
  reviewOpportunity: (
    id: number,
    decision: 'published' | 'rejected',
    note?: string,
    extra?: { placements?: OpportunityPlacement[]; featured?: boolean },
  ) =>
    write(item('opportunities', id) + '/review', {
      decision,
      note,
      ...extra,
    }),
  deleteOpportunity: (id: number) => write(item('opportunities', id), undefined, 'DELETE'),
  applications: (signal?: AbortSignal) => read<ApplicationRecord[]>('/applications', signal),
  applicationAttachmentUrl: (id: number) => apiUrl(`/engagement/applications/${id}/attachment`),
  apply: (slug: string, payload: FormData | { venture_id?: number | null; motivation: string }) =>
    write('/opportunities/' + encodeURIComponent(slug) + '/applications', payload),
  decide: (id: number, decision: string, note: string) =>
    write('/applications/' + id + '/decision', { decision, note: note || undefined }),
};
