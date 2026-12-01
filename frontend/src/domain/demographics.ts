export type GenderValue = '' | 'female' | 'male' | 'non_binary' | 'prefer_not_to_say';
export type AgeRangeValue = '' | 'under_18' | '18_24' | '25_34' | '35_44' | '45_plus';

export const GENDER_OPTIONS: { value: Exclude<GenderValue, ''>; label: string }[] = [
  { value: 'female', label: 'Female' },
  { value: 'male', label: 'Male' },
  { value: 'non_binary', label: 'Non-binary' },
  { value: 'prefer_not_to_say', label: 'Prefer not to say' },
];

export const AGE_RANGE_OPTIONS: { value: Exclude<AgeRangeValue, ''>; label: string }[] = [
  { value: 'under_18', label: 'Under 18' },
  { value: '18_24', label: '18–24' },
  { value: '25_34', label: '25–34' },
  { value: '35_44', label: '35–44' },
  { value: '45_plus', label: '45+' },
];

export function genderLabel(value?: string | null): string {
  if (!value) return 'Not specified';
  return GENDER_OPTIONS.find((opt) => opt.value === value)?.label ?? value;
}

export function ageRangeLabel(value?: string | null): string {
  if (!value) return 'Not specified';
  return AGE_RANGE_OPTIONS.find((opt) => opt.value === value)?.label ?? value;
}
