const { withAppBuildGradle } = require('expo/config-plugins');

const MARK = 'SMARTISP_RELEASE_SIGNING';

// Play Store এর জন্য release keystore দিয়ে সাইন করা হয়।
// keystore ও তার পাসওয়ার্ড repo তে নেই — বাইরের একটা keystore.properties ফাইলে
// (ডিফল্ট পথ: <user home>/SmartISP365-release-key/keystore.properties,
//  SMARTISP_KEYSTORE_PROPERTIES env দিয়ে বদলানো যায়)।
// ফাইলটা না থাকলে আগের মতো debug keystore দিয়েই সাইন হয়, বিল্ড ভাঙে না।
const block = `
// ${MARK}
def smartispKeystoreProps = { ->
    def path = System.getenv('SMARTISP_KEYSTORE_PROPERTIES') ?:
        "\${System.properties['user.home']}/SmartISP365-release-key/keystore.properties"
    def f = file(path)
    if (!f.exists()) return null
    def props = new Properties()
    f.withInputStream { props.load(it) }
    return props
}

android {
    signingConfigs {
        smartispRelease {
            def props = smartispKeystoreProps()
            if (props != null) {
                storeFile file(props['SMARTISP_STORE_FILE'])
                storePassword props['SMARTISP_STORE_PASSWORD']
                keyAlias props['SMARTISP_KEY_ALIAS']
                keyPassword props['SMARTISP_KEY_PASSWORD']
            }
        }
    }
    buildTypes {
        release {
            if (smartispKeystoreProps() != null) {
                signingConfig signingConfigs.smartispRelease
            }
        }
    }
}
`;

module.exports = function withReleaseSigning(config) {
  return withAppBuildGradle(config, (gradle) => {
    if (gradle.modResults.language !== 'groovy' || gradle.modResults.contents.includes(MARK)) {
      return gradle;
    }
    gradle.modResults.contents += block;
    return gradle;
  });
};
