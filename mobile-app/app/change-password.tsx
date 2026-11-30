import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { changePassword, restoreSession } from '../lib/api';

const colors = {
  ink: '#2F3B52',
  muted: '#6B7789',
  paper: '#F7F9FC',
  white: '#FFFFFF',
  accent: '#C4884B',
  accentDark: '#A66A35',
  line: '#E3E9F0',
};

export default function ChangePasswordScreen() {
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    setError('');
    if (newPassword !== confirmation) {
      setError('The new passwords do not match.');
      return;
    }
    setLoading(true);
    try {
      await changePassword(currentPassword, newPassword);
      const role = await restoreSession();
      if (role === 'admin') router.replace('/admin-dashboard');
      else if (role === 'employer') router.replace('/employer-dashboard');
      else if (role === 'supervisor') router.replace('/supervisor-dashboard');
      else router.replace('/dashboard');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to change password.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.safeArea}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.keyboardView}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <View>
        <Text style={styles.eyebrow}>ACCOUNT SECURITY</Text>
        <Text style={styles.title}>Set a new password</Text>
        <Text style={styles.subtitle}>Your temporary password must be replaced before you can open your workspace.</Text>

        <Field label="Current password" value={currentPassword} onChangeText={setCurrentPassword} />
        <Field label="New password" value={newPassword} onChangeText={setNewPassword} />
        <Field label="Confirm new password" value={confirmation} onChangeText={setConfirmation} />

        {error ? <Text style={styles.error}>{error}</Text> : null}
        <Pressable disabled={loading} onPress={submit} style={({ pressed }) => [styles.button, pressed && styles.pressed]}>
          <Text style={styles.buttonText}>{loading ? 'Updating...' : 'Update password'}</Text>
        </Pressable>
      </View>
      </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function Field({ label, value, onChangeText }: { label: string; value: string; onChangeText: (value: string) => void }) {
  const [passwordVisible, setPasswordVisible] = useState(false);

  return <View>
    <Text style={styles.label}>{label}</Text>
    <View style={styles.passwordInputRow}>
      <TextInput autoCapitalize="none" onChangeText={onChangeText} secureTextEntry={!passwordVisible} style={[styles.input, styles.passwordInput]} value={value} />
      <Pressable accessibilityLabel={passwordVisible ? 'Hide password' : 'Show password'} accessibilityRole="button" onPress={() => setPasswordVisible((visible) => !visible)} style={styles.passwordToggle}>
        <View style={styles.visibilityGlyph}><View style={styles.visibilityEye}><View style={styles.visibilityPupil} /></View>{!passwordVisible ? <View style={styles.visibilitySlash} /> : null}</View>
      </Pressable>
    </View>
  </View>;
}

const styles = StyleSheet.create({
  safeArea: { backgroundColor: colors.paper, flex: 1 },
  keyboardView: { flex: 1 },
  content: { padding: 28, paddingTop: 56 },
  brandMark: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 5, height: 38, justifyContent: 'center', width: 38 },
  brandMarkText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  eyebrow: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.4, marginTop: 28 },
  title: { color: colors.ink, fontSize: 29, fontWeight: '800', marginTop: 10 },
  subtitle: { color: colors.muted, fontSize: 15, lineHeight: 23, marginTop: 10 },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700', marginBottom: 7, marginTop: 22 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, color: colors.ink, fontSize: 15, paddingHorizontal: 14, paddingVertical: 13 },
  passwordInputRow: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row' },
  passwordInput: { backgroundColor: 'transparent', borderColor: 'transparent', borderWidth: 0, flex: 1 },
  passwordToggle: { paddingHorizontal: 12, paddingVertical: 12 },
  visibilityGlyph: { alignItems: 'center', height: 32, justifyContent: 'center', position: 'relative', width: 32 },
  visibilityEye: { alignItems: 'center', borderColor: colors.accentDark, borderRadius: 10, borderWidth: 1.5, height: 13, justifyContent: 'center', width: 20 },
  visibilityPupil: { backgroundColor: colors.accentDark, borderRadius: 3, height: 5, width: 5 },
  visibilitySlash: { backgroundColor: colors.accentDark, height: 2, position: 'absolute', transform: [{ rotate: '-42deg' }], width: 25 },
  button: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 8, marginTop: 28, paddingVertical: 15 },
  pressed: { backgroundColor: colors.accentDark },
  buttonText: { color: colors.white, fontSize: 14, fontWeight: '800' },
  error: { color: '#B45F4B', fontSize: 12, lineHeight: 18, marginTop: 14 },
});