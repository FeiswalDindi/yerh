import type { CohortStatus, CohortTermCode } from '../domain/cohorts';
import { laravelRequest } from './laravel-api';
import type { Product, ReviewStatus } from './laravel-programme-repository';
import type { InstitutionCohort, Venture } from './laravel-workspace-repository';

export type CohortPayload = {
  name: string;
  term_code: CohortTermCode;
  starts_on: string;
  ends_on: string;
  application_opens_at?: string | null;
  application_closes_at?: string | null;
  capacity?: number | null;
  status: CohortStatus;
  description?: string | null;
};

export type InstitutionCohortsResponse = {
  access: 'view' | 'manage';
  institution: {
    id: number;
    name: string;
    slug: string;
    kind: string;
  };
  waitlist_count: number;
  cohorts: InstitutionCohort[];
};

type Review = {
  decision: string;
  note: string;
  expected_status: ReviewStatus;
  review_version: number;
};
type InstitutionEmails = {
  members: { id: number; name: string; email: string }[];
  history: {
    id: number;
    subject: string;
    recipient_count: number;
    sent_count: number;
    failed_count: number;
    created_at: string;
  }[];
  test_delivery: boolean;
};

const path = (slug: string) => '/workspace/institutions/' + encodeURIComponent(slug);

export const institutionOperations = {
  async reviews(slug: string, signal: AbortSignal) {
    const [ventures, products] = await Promise.all([
      laravelRequest<{ data: Venture[] }>(path(slug) + '/reviews/ventures', { signal }),
      laravelRequest<{ data: Product[] }>(path(slug) + '/reviews/products', { signal }),
    ]);
    return { ventures: ventures.data, products: products.data };
  },
  review(slug: string, kind: 'ventures' | 'products', id: number, data: Review) {
    return laravelRequest(path(slug) + '/reviews/' + kind + '/' + id, { method: 'POST', data });
  },
  async emails(slug: string, signal: AbortSignal) {
    return (await laravelRequest<{ data: InstitutionEmails }>(path(slug) + '/emails', { signal }))
      .data;
  },
  async send(slug: string, data: { subject: string; body: string; user_ids: number[] }) {
    return (
      await laravelRequest<{ data: { recipient_count: number } }>(path(slug) + '/emails', {
        method: 'POST',
        data,
      })
    ).data;
  },
  async cohorts(slug: string, signal?: AbortSignal) {
    return (
      await laravelRequest<{ data: InstitutionCohortsResponse }>(path(slug) + '/cohorts', {
        signal,
      })
    ).data;
  },
  createCohort(slug: string, data: CohortPayload) {
    return laravelRequest<{ data: { id: number; status: CohortStatus } }>(path(slug) + '/cohorts', {
      method: 'POST',
      data,
    });
  },
  updateCohort(slug: string, id: number, data: CohortPayload) {
    return laravelRequest<{ data: { id: number; status: CohortStatus } }>(
      path(slug) + '/cohorts/' + id,
      { method: 'PATCH', data },
    );
  },
  deleteCohort(slug: string, id: number) {
    return laravelRequest<{ data: { deleted: boolean } }>(path(slug) + '/cohorts/' + id, {
      method: 'DELETE',
    });
  },
};
