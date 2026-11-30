import { useState } from 'react';
import { router } from 'expo-router';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { requestPasswordReset } from '../lib/api';
import { isValidEmail } from '../lib/validation';

const colors = { ink: '#1C2B3A', muted: '#5E6B72', paper: '#F4F5F1', white: '#FFFFFF', accent: '#B98A2E', accentDark: '#96701F', forest: '#2B4B3C', line: '#E1E0D6', success: '#2B4B3C', danger: '#A24C38' };

export default function ForgotPasswordScreen() {
  const [email, setEmail] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    setError('');
    setMessage('');
    if (!isValidEmail(email)) {
      setError('Enter a valid email address.');
      return;
    }
    setLoading(true);
    try {
      const response = await requestPasswordReset(email.trim());
      setMessage(response.message);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to request a password reset.');
    } finally {
      setLoading(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.replace('/login')} style={styles.back}><Text style={styles.backText}>‹ Back to login</Text></Pressable>
        <Text style={styles.eyebrow}>ACCOUNT SECURITY</Text>
        <Text style={styles.title}>Forgot password?</Text>
        <Text style={styles.subtitle}>Enter your account email and we’ll send a one-time reset code if an active account matches.</Text>

        <View style={styles.form}>
          <Text style={styles.label}>Email address</Text>
          <TextInput
            autoCapitalize="none"
            autoComplete="email"
            keyboardType="email-address"
            maxLength={254}
            onChangeText={setEmail}
            onSubmitEditing={submit}
            placeholder="you@example.com"
            placeholderTextColor="#87918C"
            returnKeyType="send"
            style={styles.input}
            value={email}
          />
          {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
          {message ? <Text accessibilityRole="alert" style={styles.success}>{message}</Text> : null}
          {message ? <Pressable onPress={() => router.push('/reset-password')} style={styles.codeLink}>
            <Text style={styles.codeLinkText}>Enter reset code</Text>
          </Pressable> : null}
          <Pressable disabled={loading} onPress={submit} style={({ pressed }) => [styles.submit, pressed && styles.pressed, loading && styles.disabled]}>
            <Text style={styles.submitText}>{loading ? 'Sending...' : 'Send reset code'}</Text>
          </Pressable>
        </View>

        <Text style={styles.note}>Your new password must be at least 8 characters and include uppercase and lowercase letters, a number, and a special character. Avoid common, sequential, or repeated-character patterns.</Text>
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
  brandMark: { alignItems: 'center', backgroundColor: colors.forest, borderRadius: 22, height: 44, justifyContent: 'center', width: 44 },
  brandInitial: { color: colors.white, fontFamily: 'Georgia', fontSize: 22, fontWeight: '700' },
  eyebrow: { color: colors.accent, fontSize: 11, fontWeight: '800', letterSpacing: 1.4, marginTop: 24 },
  title: { color: colors.ink, fontFamily: 'Georgia', fontSize: 30, fontWeight: '700', marginTop: 8 },
  subtitle: { color: colors.muted, fontSize: 14, lineHeight: 21, marginTop: 10 },
  form: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 24, padding: 18 },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700', marginBottom: 7 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 15, paddingHorizontal: 13, paddingVertical: 12 },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 18, paddingVertical: 13 },
  pressed: { backgroundColor: colors.accentDark },
  disabled: { opacity: 0.65 },
  submitText: { color: colors.white, fontSize: 14, fontWeight: '800' },
  error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 10 },
  success: { color: colors.success, fontSize: 12, lineHeight: 18, marginTop: 10 },
  codeLink: { alignItems: 'center', marginTop: 12, paddingVertical: 8 },
  codeLinkText: { color: colors.accentDark, fontSize: 13, fontWeight: '800' },
  note: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 18 },
});
