const { withProjectBuildGradle } = require('expo/config-plugins');

const MARK = 'WORKLETS_STABLE_API_TARGET';

// Groovy → CMake → ninja → cmd: প্রতিটি ধাপ একটা করে escape খায়,
// তাই ছয়টা ব্যাকস্ল্যাশ দিলে কম্পাইলারে গিয়ে পৌঁছায় \"0.15.0\"
const quote = '\\'.repeat(6) + '"';

const block = (version) => `
// expo-modules-core এর worklets অংশে ম্যাক্রোটা যোগ করা হচ্ছে (plugins/with-worklets-stable-api.js)
subprojects { subproject ->
  if (subproject.name == 'expo-modules-core') {
    subproject.afterEvaluate {
      subproject.android.defaultConfig.externalNativeBuild.cmake.cppFlags += '-D${MARK}=${quote}${version}${quote}'
    }
  }
}
`;

module.exports = function withWorkletsStableApi(config) {
  const version = require('react-native-worklets/package.json').version;

  return withProjectBuildGradle(config, (gradle) => {
    if (gradle.modResults.language !== 'groovy' || gradle.modResults.contents.includes(MARK)) {
      return gradle;
    }
    gradle.modResults.contents += block(version);
    return gradle;
  });
};
