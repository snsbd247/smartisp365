// লগিন: কাস্টমার আইডি + পাসওয়ার্ড, অথবা মোবাইলে আসা কোড
import { useEffect, useState } from 'react';
import { Platform, Text, View } from 'react-native';
import { loginOptions, sendOtp } from '../src/api/auth';
import Button from '../src/components/Button';
import Card from '../src/components/Card';
import Field from '../src/components/Field';
import Screen from '../src/components/Screen';
import { useI18n } from '../src/i18n';
import { useAuth } from '../src/state/AuthContext';
import { fontSize, spacing, useTheme } from '../src/theme';

// টোকেনের নাম — ফোনের মডেল (সার্ভারে সর্বোচ্চ ৬৪ অক্ষর)
const deviceName = String(Platform.constants?.Model || Platform.OS).slice(0, 64);

export default function Login() {
  const { login, otpLogin } = useAuth();
  const { t, lang, setLanguage } = useI18n();
  const { colors } = useTheme();
  const [otpAvailable, setOtpAvailable] = useState(false);
  const [mode, setMode] = useState('password');
  const [id, setId] = useState('');
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  const [sentMessage, setSentMessage] = useState('');
  const [errors, setErrors] = useState({});
  const [failure, setFailure] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    // SMS প্রোভাইডার না থাকলে সার্ভার OTP বন্ধ রাখে; তখন বোতামও দেখাই না
    loginOptions()
      .then((options) => setOtpAvailable(Boolean(options?.otp)))
      .catch(() => {});
  }, []);

  const otp = mode === 'otp';
  const codeSent = otp && sentMessage !== '';

  async function run(action) {
    setBusy(true);
    setFailure('');
    setErrors({});
    try {
      await action();
    } catch (error) {
      const fields = { id: error.errors?.login?.[0], password: error.errors?.password?.[0], code: error.errors?.code?.[0] };
      setErrors(fields);
      if (!Object.values(fields).some(Boolean)) setFailure(error.message);
    } finally {
      setBusy(false);
    }
  }

  function requestCode() {
    if (!id.trim()) return setErrors({ id: t('login.idRequired') });
    return run(async () => {
      await sendOtp({ mobile_or_code: id.trim() });
      setCode('');
      setSentMessage('sent');
    });
  }

  function submit() {
    if (otp && !codeSent) return requestCode();
    const missing = {};
    if (!id.trim()) missing.id = t('login.idRequired');
    if (!otp && !password) missing.password = t('login.passwordRequired');
    if (otp && code.length !== 6) missing.code = t('login.codeRequired');
    if (Object.keys(missing).length) return setErrors(missing);

    const values = { mobile_or_code: id.trim(), device_name: deviceName };
    return run(() => (otp ? otpLogin({ ...values, code }) : login({ ...values, password })));
  }

  function switchMode() {
    setMode(otp ? 'password' : 'otp');
    setSentMessage('');
    setErrors({});
    setFailure('');
  }

  return (
    <Screen edges={['top', 'bottom', 'left', 'right']} contentStyle={{ justifyContent: 'center' }}>
      <View style={{ alignItems: 'center', gap: spacing.xs }}>
        <Text style={{ color: colors.primary, fontSize: fontSize.xxl, fontWeight: '700' }}>{t('app.name')}</Text>
        <Text style={{ color: colors.muted, fontSize: fontSize.md }}>{t('login.title')}</Text>
      </View>

      <Card style={{ gap: spacing.md }}>
        <Field
          label={otp ? t('login.idOrMobile') : t('login.id')}
          hint={t('login.idHint')}
          value={id}
          onChangeText={(value) => {
            setId(value);
            setSentMessage('');
          }}
          error={errors.id}
          autoCapitalize="none"
          autoCorrect={false}
        />
        {!otp ? (
          <Field
            label={t('login.password')}
            value={password}
            onChangeText={setPassword}
            error={errors.password}
            secureTextEntry
            autoCapitalize="none"
            onSubmitEditing={submit}
          />
        ) : null}
        {codeSent ? (
          <Field
            label={t('login.code')}
            value={code}
            onChangeText={setCode}
            error={errors.code}
            keyboardType="number-pad"
            autoComplete="sms-otp"
            maxLength={6}
            onSubmitEditing={submit}
          />
        ) : null}
        {failure ? <Text style={{ color: colors.danger, fontSize: fontSize.sm }}>{failure}</Text> : null}
        <Button title={otp && !codeSent ? t('login.sendCode') : t('login.submit')} onPress={submit} loading={busy} />
        {codeSent ? <Button title={t('login.resend')} onPress={requestCode} variant="link" disabled={busy} /> : null}
        {otpAvailable ? (
          <Button title={otp ? t('login.usePassword') : t('login.useOtp')} onPress={switchMode} variant="outline" disabled={busy} />
        ) : null}
      </Card>

      <Button title={lang === 'bn' ? 'English' : 'বাংলা'} onPress={() => setLanguage(lang === 'bn' ? 'en' : 'bn')} variant="link" />
    </Screen>
  );
}
