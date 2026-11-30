import { useState } from 'react';
import { router } from 'expo-router';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { resetPassword } from '../lib/api';

const colors = { ink: '#1C2B3A', muted: '#5E6B72', paper: '#F4F5F1', white: '#FFFFFF', accent: '#B98A2E', accentDark: '#96701F', line: '#E1E0D6', success: '#2B4B3C', danger: '#A24C38' };

export default function ResetPasswordScreen() {
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    setError('');
    if (!/^\d{6}$/.test(code)) {
      setError('Enter the six-digit code sent to your email.');
      return;
    }
    if (password !== confirmPassword) {
      setError('The passwords do not match.');
      return;
    }
    setLoading(true);
    try {
      const response = await resetPassword(code, password);
      router.replace({ pathname: '/login', params: { message: response.message } });
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to reset your password.');
    } finally {
      setLoading(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.replace('/login')} style={styles.back}><Text style={styles.backText}>‹ Back to login</Text></Pressable>
        <Text style={styles.eyebrow}>ACCOUNT SECURITY</Text>
        <Text style={styles.title}>Reset password</Text>
        <Text style={styles.subtitle}>Enter the one-time code from your email and choose a new password.</Text>
        <View style={styles.form}>
          <Text style={styles.label}>One-time code</Text>
          <TextInput
            autoComplete="one-time-code"
            keyboardType="number-pad"
            maxLength={6}
            onChangeText={(value) => setCode(value.replace(/\D/g, '').slice(0, 6))}
            placeholder="000000"
            placeholderTextColor="#87918C"
            style={styles.input}
            value={code}
          />
          <Text style={styles.label}>New password</Text>
          <TextInput secureTextEntry onChangeText={setPassword} placeholder="New password" style={styles.input} value={password} />
          <Text style={styles.label}>Confirm password</Text>
          <TextInput secureTextEntry onChangeText={setConfirmPassword} placeholder="Confirm password" style={styles.input} value={confirmPassword} />
          {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
          <Pressable disabled={loading} onPress={submit} style={({ pressed }) => [styles.submit, pressed && styles.pressed, loading && styles.disabled]}>
            <Text style={styles.submitText}>{loading ? 'Resetting...' : 'Reset password'}</Text>
          </Pressable>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { flexGrow: 1, padding: 24, paddingBottom: 40, paddingTop: 22 },
  back: { alignSelf: 'flex-start', marginBottom: 35, paddingVertical: 8 },
  backText: { color: colors.accentDark, fontSize: 13, fontWeight: '700' },
  eyebrow: { color: colors.accent, fontSize: 11, fontWeight: '800', letterSpacing: 1.4, marginTop: 24 },
  title: { color: colors.ink, fontFamily: 'Georgia', fontSize: 30, fontWeight: '700', marginTop: 8 },
  subtitle: { color: colors.muted, fontSize: 14, lineHeight: 21, marginTop: 10 },
  form: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 24, padding: 18 },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700', marginBottom: 7, marginTop: 14 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 15, paddingHorizontal: 13, paddingVertical: 12 },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 18, paddingVertical: 13 },
  pressed: { backgroundColor: colors.accentDark },
  disabled: { opacity: 0.65 },
  submitText: { color: colors.white, fontSize: 14, fontWeight: '800' },
  error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 10 },
});
