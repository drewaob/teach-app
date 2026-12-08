import ar from '../locales/ar.json';
import en from '../locales/en.json';
import fr from '../locales/fr.json';

function keys(obj: Record<string, unknown>, prefix = ''): string[] {
  return Object.entries(obj).flatMap(([k, v]) =>
    typeof v === 'object' && v !== null ? keys(v as Record<string, unknown>, `${prefix}${k}.`) : [`${prefix}${k}`],
  );
}

describe('locales', () => {
  const base = keys(en).sort();
  it('FR has exactly the same keys as EN', () => expect(keys(fr).sort()).toEqual(base));
  it('AR has exactly the same keys as EN', () => expect(keys(ar).sort()).toEqual(base));
  it('never uses the wrong Arabic spelling of Coptic', () => {
    expect(JSON.stringify(ar)).not.toContain('كوبي');
  });
});
