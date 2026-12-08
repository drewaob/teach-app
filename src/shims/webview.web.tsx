import { createElement } from 'react';
import type { CSSProperties } from 'react';

interface Props {
  source: { uri?: string; html?: string };
  style?: CSSProperties | CSSProperties[];
  [key: string]: unknown;
}

/** Web preview replacement for react-native-webview: a plain iframe. */
export function WebView({ source, style }: Props) {
  const flat = Object.assign({ border: 0, width: '100%', height: '100%', flex: 1 }, ...(Array.isArray(style) ? style : [style]));
  return createElement('iframe', {
    src: source.uri,
    srcDoc: source.html,
    style: flat,
    allow: 'autoplay; fullscreen; picture-in-picture',
    allowFullScreen: true,
    sandbox: 'allow-scripts allow-same-origin allow-popups allow-forms',
  });
}

export default WebView;
