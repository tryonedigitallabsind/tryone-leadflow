import { describe, expect, it } from 'vitest';
import { inZone, label, money, monthGrid, query } from './format';

describe('format', () => {
  it('labels stored values', () => expect(label('follow_up')).toBe('Follow up'));
  it('formats money and leaves blanks blank', () => {
    expect(money(150000)).toBe('₹1,50,000');
    expect(money(null)).toBe('—');
  });
  it('builds whole weeks for a month', () => {
    const weeks = monthGrid(2026, 11);
    expect(weeks[0][0]).toBe('2026-11-30');
    expect(weeks.at(-1).at(-1)).toBe('2027-01-03');
    expect(weeks.every((w) => w.length === 7)).toBe(true);
  });
  it('shows an instant in the organization time zone', () => expect(inZone('2026-12-25T20:00:00Z', 'Asia/Kolkata')).toBe('2026-12-26T01:30'));
  it('drops empty query values', () => expect(query({ q: 'a b', status: '' })).toBe('q=a+b'));
});
