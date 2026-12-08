import { decodeEntities } from '@/lib/text';

describe('decodeEntities', () => {
  it('decodes numeric, hex and named entities', () => {
    expect(decodeEntities('Faith &#8211; Diploma &amp; Life')).toBe('Faith – Diploma & Life');
    expect(decodeEntities('L&#x2019;&eacute;cole')).toBe('L’&eacute;cole');
    expect(decodeEntities('A &nbsp;B')).toBe('A  B');
  });
  it('leaves plain text alone', () => {
    expect(decodeEntities('Introduction to Christian Counselling')).toBe('Introduction to Christian Counselling');
  });
});
