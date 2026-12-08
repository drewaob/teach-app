import { useColorScheme } from 'react-native';

export const palette = {
  navy: '#0F145B',
  navy2: '#1B2A6B',
  burgundy: '#90282B',
  bg: '#F5F6FA',
  text: '#181818',
  muted: '#555B70',
};

export type Colors = {
  bg: string;
  surface: string;
  text: string;
  muted: string;
  primary: string;
  primaryText: string;
  accent: string;
  onAccent: string;
  border: string;
  error: string;
  link: string;
};

export const lightColors: Colors = {
  bg: palette.bg,
  surface: '#FFFFFF',
  text: palette.text,
  muted: palette.muted,
  primary: palette.navy,
  primaryText: '#FFFFFF',
  accent: palette.burgundy,
  onAccent: '#FFFFFF',
  border: '#D8DBE8',
  error: '#B3261E',
  link: palette.navy2,
};

export const darkColors: Colors = {
  bg: '#0A0C22',
  surface: '#141939',
  text: '#F1F2F8',
  muted: '#B3B8D0',
  primary: '#8E9AF5',
  primaryText: '#0A0C22',
  accent: '#B53A3E',
  onAccent: '#FFFFFF',
  border: '#2A3160',
  error: '#FF8A80',
  link: '#A9B4FF',
};

export const fonts = {
  heading: 'LeagueSpartan_700Bold',
  headingMedium: 'LeagueSpartan_600SemiBold',
  body: 'Poppins_400Regular',
  bodyMedium: 'Poppins_500Medium',
  bodyBold: 'Poppins_600SemiBold',
};

export const spacing = { xs: 4, sm: 8, md: 16, lg: 24, xl: 32 };
export const radius = { sm: 8, md: 12, lg: 16 };
/** Minimum touch target size (px). */
export const MIN_TOUCH = 44;

export function useTheme() {
  const scheme = useColorScheme();
  const dark = scheme === 'dark';
  return { dark, colors: dark ? darkColors : lightColors };
}
