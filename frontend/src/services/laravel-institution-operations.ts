import { laravelRequest } from './laravel-api';
import type { Product, ReviewStatus } from './laravel-programme-repository';
import type { Venture } from './laravel-workspace-repository';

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
};
