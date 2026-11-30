import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getSavedLoginAccounts, login, removeSavedLoginAccount, restoreSession, saveLoginAccount, type SavedLoginAccount } from '../lib/api';
import { isValidEmail } from '../lib/validation';

const colors = { ink: '#1C2B3A', muted: '#5E6B72', paper: '#F4F5F1', white: '#FFFFFF', accent: '#B98A2E', accentDark: '#96701F', forest: '#2B4B3C', line: '#E1E0D6', danger: '#A24C38' };

export default function LoginScreen() {
  const [accountType, setAccountType] = useState<'student' | 'staff'>('student');
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [savedAccounts, setSavedAccounts] = useState<SavedLoginAccount[]>([]);
  const [rememberAccount, setRememberAccount] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    getSavedLoginAccounts().then(setSavedAccounts).catch(() => undefined);
    restoreSession().then((role) => {
      if (role === 'admin') router.replace('/admin-dashboard');
      else if (role === 'employer') router.replace('/employer-dashboard');
      else if (role === 'supervisor') router.replace('/supervisor-dashboard');
      else if (role) router.replace('/dashboard');
    });
  }, []);

  const submit = async () => {
    setError('');
    if (accountType === 'staff' && !isValidEmail(identifier)) {
      setError('Enter a valid email address.');
      return;
    }
    setLoading(true);
    try {
      const response = await login(identifier.trim(), password, accountType);
      if (rememberAccount && identifier.trim() && password) {
        try {
          await saveLoginAccount({ accountType, identifier: identifier.trim(), password, label: identifier.trim() });
          setSavedAccounts(await getSavedLoginAccounts());
        } catch {
          // A secure-storage failure should not prevent sign-in.
        }
      }
      if (response.user.force_password_change) router.replace('/change-password');
      else if (response.user.role === 'admin') router.replace('/admin-dashboard');
      else if (response.user.role === 'employer') router.replace('/employer-dashboard');
      else if (response.user.role === 'supervisor') router.replace('/supervisor-dashboard');
      else router.replace('/dashboard');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to sign in.');
    } finally {
      setLoading(false);
    }
  };

  const selectAccount = (account: SavedLoginAccount) => {
    setAccountType(account.accountType);
    setIdentifier(account.identifier);
    setPassword(account.password);
    setRememberAccount(true);
    setError('');
  };

  const forgetAccount = async (account: SavedLoginAccount) => {
    try {
      await removeSavedLoginAccount(account.accountType, account.identifier);
      setSavedAccounts((current) => current.filter((saved) => saved.accountType !== account.accountType || saved.identifier !== account.identifier));
      if (identifier === account.identifier && accountType === account.accountType) {
        setIdentifier('');
        setPassword('');
        setRememberAccount(false);
      }
    } catch {
      setError('Could not remove the saved account from this device.');
    }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.replace('/')} style={styles.back}><Text style={styles.backText}>‹ Back to home</Text></Pressable>
        <Text style={styles.eyebrow}>ACCOUNT ACCESS</Text>
        <Text style={styles.title}>Welcome back</Text>
        <Text style={styles.subtitle}>Sign in to continue to your workspace.</Text>
        <Text style={styles.subtitle}>Student accounts are created by your administrator. Contact them for your sign-in details.</Text>

        <View style={styles.form}>
          {savedAccounts.length ? <View style={styles.savedAccounts}>
            <Text style={styles.savedHeading}>Saved accounts</Text>
            {savedAccounts.map((account) => <View key={`${account.accountType}:${account.identifier}`} style={styles.savedRow}>
              <Pressable onPress={() => selectAccount(account)} style={styles.savedSelect} accessibilityRole="button" accessibilityLabel={`Use saved account ${account.label}`}>
                <Text numberOfLines={1} style={styles.savedLabel}>{account.label}</Text>
                <Text style={styles.savedType}>{account.accountType === 'student' ? 'Student' : 'Admin / Employer / Supervisor'}</Text>
              </Pressable>
              <Pressable onPress={() => forgetAccount(account)} style={styles.removeSaved} accessibilityRole="button" accessibilityLabel={`Forget ${account.label}`}><Text style={styles.removeSavedText}>Forget</Text></Pressable>
            </View>)}
          </View> : null}

          <View style={styles.tabs}>
            <Pressable onPress={() => { setAccountType('student'); setIdentifier(''); setPassword(''); setRememberAccount(false); setError(''); }} style={[styles.tab, accountType === 'student' && styles.tabActive]}><Text style={[styles.tabText, accountType === 'student' && styles.tabTextActive]}>Student</Text></Pressable>
            <Pressable onPress={() => { setAccountType('staff'); setIdentifier(''); setPassword(''); setRememberAccount(false); setError(''); }} style={[styles.tab, accountType === 'staff' && styles.tabActive]}><Text style={[styles.tabText, accountType === 'staff' && styles.tabTextActive]}>Admin / Employer / Supervisor</Text></Pressable>
          </View>

          <Text style={styles.label}>{accountType === 'student' ? 'Student number' : 'Email address'}</Text>
          <TextInput autoComplete="username" textContentType="username" autoCapitalize="none" keyboardType={accountType === 'student' ? 'number-pad' : 'email-address'} onChangeText={setIdentifier} placeholder={accountType === 'student' ? 'e.g. 2401002675' : 'name@example.com'} placeholderTextColor="#87918C" style={styles.input} value={identifier}/>

          <Text style={styles.label}>Password</Text>
          <View style={styles.passwordRow}>
            <TextInput autoComplete="current-password" textContentType="password" onChangeText={setPassword} placeholder="Enter your password" placeholderTextColor="#87918C" secureTextEntry={!showPassword} style={[styles.input, styles.passwordInput]} value={password}/>
            <Pressable accessibilityLabel={showPassword ? 'Hide password' : 'Show password'} accessibilityRole="button" onPress={() => setShowPassword((visible) => !visible)} style={styles.visibilityButton}>
              <View style={styles.visibilityGlyph}><View style={styles.visibilityEye}><View style={styles.visibilityPupil}/></View>{!showPassword ? <View style={styles.visibilitySlash}/> : null}</View>
            </Pressable>
          </View>

          <Pressable onPress={() => setRememberAccount((remember) => !remember)} accessibilityRole="checkbox" accessibilityState={{ checked: rememberAccount }} style={styles.rememberRow}>
            <View style={[styles.checkbox, rememberAccount && styles.checkboxChecked]}>{rememberAccount ? <Text style={styles.checkboxMark}></Text> : null}</View>
            <Text style={styles.rememberText}>Remember this account on this device</Text>
          </Pressable>
          <Pressable onPress={() => router.push('/forgot-password')} style={styles.forgot}><Text style={styles.forgotText}>Forgot password?</Text></Pressable>

          {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
          <View style={styles.actions}>
            <Pressable disabled={loading} onPress={submit} style={({ pressed }) => [styles.loginButton, pressed && styles.pressed, loading && styles.disabled]}><Text style={styles.loginText}>{loading ? 'Signing in...' : 'Login'}</Text></Pressable>
          </View>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { flexGrow: 1, padding: 24, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', marginBottom: 25, paddingVertical: 7 },
  backText: { color: colors.accentDark, fontSize: 13, fontWeight: '700' },
  brandMark: { alignItems: 'center', backgroundColor: colors.forest, borderRadius: 22, height: 44, justifyContent: 'center', width: 44 },
  brandInitial: { color: colors.white, fontFamily: 'Georgia', fontSize: 22, fontWeight: '700' },
  eyebrow: { color: colors.accent, fontSize: 11, fontWeight: '800', letterSpacing: 1.4, marginTop: 22 },
  title: { color: colors.ink, fontFamily: 'Georgia', fontSize: 29, fontWeight: '700', marginTop: 7 },
  subtitle: { color: colors.muted, fontSize: 14, lineHeight: 21, marginTop: 8 },
  form: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 20, padding: 18 },
  savedAccounts: { marginBottom: 15 },
  savedHeading: { color: colors.muted, fontSize: 12, fontWeight: '700', marginBottom: 7 },
  savedRow: { alignItems: 'center', backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', marginTop: 6, minHeight: 50, paddingLeft: 11, paddingRight: 4 },
  savedSelect: { flex: 1, justifyContent: 'center', minHeight: 46 },
  savedLabel: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  savedType: { color: colors.muted, fontSize: 10, marginTop: 2 },
  removeSaved: { alignItems: 'center', borderColor: colors.line, borderRadius: 6, borderWidth: 1, justifyContent: 'center', minHeight: 36, paddingHorizontal: 8 },
  removeSavedText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  tabs: { backgroundColor: '#F1F0E9', borderRadius: 7, flexDirection: 'row', marginBottom: 15, padding: 3 },
  tab: { alignItems: 'center', borderRadius: 6, flex: 1, paddingVertical: 9 },
  tabActive: { backgroundColor: colors.white },
  tabText: { color: colors.muted, fontSize: 12, fontWeight: '700' },
  tabTextActive: { color: colors.forest },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700', marginBottom: 7, marginTop: 14 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 15, paddingHorizontal: 13, paddingVertical: 12 },
  passwordRow: { justifyContent: 'center', position: 'relative' },
  passwordInput: { paddingRight: 76 },
  visibilityButton: { alignItems: 'center', bottom: 0, justifyContent: 'center', paddingHorizontal: 12, position: 'absolute', right: 0, top: 0 },
  visibilityGlyph: { alignItems: 'center', height: 32, justifyContent: 'center', position: 'relative', width: 32 },
  visibilityEye: { alignItems: 'center', borderColor: colors.accentDark, borderRadius: 10, borderWidth: 1.5, height: 13, justifyContent: 'center', width: 20 },
  visibilityPupil: { backgroundColor: colors.accentDark, borderRadius: 3, height: 5, width: 5 },
  visibilitySlash: { backgroundColor: colors.accentDark, height: 2, position: 'absolute', transform: [{ rotate: '-42deg' }], width: 25 },
  rememberRow: { alignItems: 'center', flexDirection: 'row', gap: 9, marginTop: 14 },
  checkbox: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 4, borderWidth: 1, height: 20, justifyContent: 'center', width: 20 },
  checkboxChecked: { backgroundColor: colors.forest, borderColor: colors.forest },
  checkboxMark: { color: colors.white, fontSize: 13, fontWeight: '800', lineHeight: 16 },
  rememberText: { color: colors.muted, flex: 1, fontSize: 12 },
  forgot: { alignSelf: 'flex-end', marginTop: 11, paddingVertical: 5 },
  forgotText: { color: colors.accentDark, fontSize: 12, fontWeight: '700' },
  error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 12 },
  actions: { flexDirection: 'row', gap: 12, justifyContent: 'center', marginTop: 20 },
  loginButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, justifyContent: 'center', minHeight: 48, paddingHorizontal: 28 },
  loginText: { color: colors.white, fontSize: 14, fontWeight: '800' },
  pressed: { backgroundColor: colors.accentDark },
  disabled: { opacity: 0.65 },
});
