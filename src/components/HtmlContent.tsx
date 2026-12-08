import { useRouter } from 'expo-router';
import { useWindowDimensions } from 'react-native';
import RenderHtml from 'react-native-render-html';

import { fonts, spacing, useTheme } from '@/theme';

/** Themed HTML renderer. Links open in the in-app viewer (PDFs included). */
export function HtmlContent({ html, padding = spacing.lg }: { html: string; padding?: number }) {
  const { colors } = useTheme();
  const { width } = useWindowDimensions();
  const router = useRouter();
  const base = { color: colors.text, fontFamily: fonts.body, fontSize: 16, lineHeight: 26 };
  return (
    <RenderHtml
      contentWidth={width - padding * 2}
      source={{ html }}
      baseStyle={base}
      enableExperimentalMarginCollapsing
      renderersProps={{
        a: {
          onPress: (_event: unknown, href: string) => {
            if (!/^https?:\/\//i.test(href)) return;
            const pdf = /\.pdf(\?|#|$)/i.test(href);
            router.push({ pathname: '/viewer', params: { url: href, kind: pdf ? 'pdf' : 'web' } });
          },
        },
      }}
      tagsStyles={{
        a: { color: colors.link, textDecorationLine: 'underline' },
        p: { marginTop: 0, marginBottom: 12 },
        h1: { fontFamily: fonts.heading, fontSize: 24, lineHeight: 30, marginTop: 16, marginBottom: 8 },
        h2: { fontFamily: fonts.headingMedium, fontSize: 20, lineHeight: 26, marginTop: 16, marginBottom: 8 },
        h3: { fontFamily: fonts.headingMedium, fontSize: 18, lineHeight: 24, marginTop: 14, marginBottom: 6 },
        h4: { fontFamily: fonts.headingMedium, fontSize: 16, lineHeight: 22, marginTop: 12, marginBottom: 4 },
        li: { marginBottom: 6 },
        ul: { marginBottom: 12, paddingLeft: 4 },
        ol: { marginBottom: 12, paddingLeft: 4 },
        strong: { fontFamily: fonts.bodyMedium },
        b: { fontFamily: fonts.bodyMedium },
        dt: { fontFamily: fonts.bodyMedium, marginTop: 8 },
        dd: { marginBottom: 8, marginLeft: 0 },
        td: { padding: 8, borderWidth: 1, borderColor: colors.border },
        th: { padding: 8, borderWidth: 1, borderColor: colors.border, fontFamily: fonts.bodyMedium },
        blockquote: { borderLeftWidth: 3, borderLeftColor: colors.accent, paddingLeft: 12, marginLeft: 0 },
      }}
      ignoredDomTags={['script', 'style']}
    />
  );
}
