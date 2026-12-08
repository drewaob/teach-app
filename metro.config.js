const path = require('path');
const { getDefaultConfig } = require('expo/metro-config');

const config = getDefaultConfig(__dirname);
const upstream = config.resolver.resolveRequest;

// Web preview: native-only WebView packages are replaced by an iframe shim.
config.resolver.resolveRequest = (context, moduleName, platform) => {
  if (platform === 'web' && (moduleName === 'react-native-webview' || moduleName === 'react-native-web-webview')) {
    return { type: 'sourceFile', filePath: path.resolve(__dirname, 'src/shims/webview.web.tsx') };
  }
  return (upstream ?? context.resolveRequest)(context, moduleName, platform);
};

module.exports = config;
