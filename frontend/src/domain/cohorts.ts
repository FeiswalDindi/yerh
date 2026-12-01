export type CohortTermCode = 'jan-apr' | 'may-aug' | 'sept-dec' | 'custom';
export type CohortStatus = 'upcoming' | 'open' | 'in_progress' | 'completed' | 'archived';

export const COHORT_TERM_OPTIONS: readonly { value: CohortTermCode; label: string }[] = [
  { value: 'jan-apr', label: 'JAN–APR' },
  { value: 'may-aug', label: 'MAY–AUG' },
  { value: 'sept-dec', label: 'SEPT–DEC' },
  { value: 'custom', label: 'Custom period' },
];

export const COHORT_STATUS_OPTIONS: readonly {
  value: CohortStatus;
  label: string;
  hint: string;
}[] = [
  { value: 'upcoming', label: 'Upcoming', hint: 'Scheduled; intake not open yet' },
  { value: 'open', label: 'Open for intake', hint: 'Affiliated members can submit ventures' },
  { value: 'in_progress', label: 'In progress', hint: 'Cohort running; new intake closed' },
  { value: 'completed', label: 'Completed', hint: 'Cohort finished' },
  { value: 'archived', label: 'Archived', hint: 'Read-only historical record' },
];

export function cohortTermLabel(termCode?: string | null): string {
  switch (termCode) {
    case 'jan-apr':
      return 'JAN–APR';
    case 'may-aug':
      return 'MAY–AUG';
    case 'sept-dec':
      return 'SEPT–DEC';
    case 'custom':
      return 'Custom';
    default:
      return termCode ? termCode.toUpperCase() : '';
  }
}

export function cohortStatusLabel(status?: string | null): string {
  switch (status) {
    case 'upcoming':
      return 'Upcoming';
    case 'open':
      return 'Open';
    case 'in_progress':
      return 'In progress';
    case 'completed':
      return 'Completed';
    case 'archived':
      return 'Archived';
    default:
      return status ?? '';
  }
}

export function defaultCohortPreset(
  term: CohortTermCode,
  year: number,
): {
  name: string;
  starts_on: string;
  ends_on: string;
} {
  if (term === 'jan-apr') {
    return {
      name: `JAN–APR ${year}`,
      starts_on: `${year}-01-01`,
      ends_on: `${year}-04-30`,
    };
  }
  if (term === 'may-aug') {
    return {
      name: `MAY–AUG ${year}`,
      starts_on: `${year}-05-01`,
      ends_on: `${year}-08-31`,
    };
  }
  if (term === 'sept-dec') {
    return {
      name: `SEPT–DEC ${year}`,
      starts_on: `${year}-09-01`,
      ends_on: `${year}-12-31`,
    };
  }
  return {
    name: `Cohort ${year}`,
    starts_on: `${year}-01-01`,
    ends_on: `${year}-04-30`,
  };
}

export function formatCohortRange(startsOn?: string | null, endsOn?: string | null): string {
  if (!startsOn && !endsOn) return '';
  const fmt = (raw?: string | null) => {
    if (!raw) return '';
    const parsed = Date.parse(raw.slice(0, 10) + 'T00:00:00Z');
    if (Number.isNaN(parsed)) return raw;
    return new Date(parsed).toLocaleDateString('en-KE', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      timeZone: 'UTC',
    });
  };
  const start = fmt(startsOn);
  const end = fmt(endsOn);
  return start && end ? `${start} – ${end}` : start || end;
}
