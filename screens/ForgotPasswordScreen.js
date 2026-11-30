// screens/ForgotPasswordScreen.js
import React, { useState } from 'react';
import {
  StyleSheet,
  Text,
  View,
  TouchableOpacity,
  TextInput,
  SafeAreaView,
  StatusBar,
  Alert,
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../services/api';

const COLORS = {
  primary: '#1976D2',
  text: '#1A1A1A',
  muted: '#6B7280',
  border: '#E5E7EB',
  bg: '#F5F7FA',
  white: '#FFFFFF',
  success: '#059669',
};

export default function ForgotPasswordScreen({ navigation }) {
  // Stage 1: request token  |  Stage 2: enter token + new password
  const [stage, setStage] = useState(1);
  const [email, setEmail] = useState('');
  const [token, setToken] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [loading, setLoading] = useState(false);

  // ---------- Stage 1: Request reset token ----------
  const handleRequestToken = async () => {
    if (!email.trim()) {
      Alert.alert('Missing Email', 'Please enter your email address.');
      return;
    }
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email.trim())) {
      Alert.alert('Invalid Email', 'Please enter a valid email address.');
      return;
    }

    setLoading(true);
    try {
      const res = await api.post('/auth/forgot_password.php', { email: email.trim() });
      if (res.data.success) {
        Alert.alert(
          'Check your email',
          res.data.message || 'If that email is registered, a reset token has been sent.',
          [{ text: 'OK', onPress: () => setStage(2) }]
        );
      } else {
        Alert.alert('Error', res.data.message || 'Could not process request.');
      }
    } catch (err) {
      Alert.alert('Error', err.response?.data?.message || 'Network error. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  // ---------- Stage 2: Reset password ----------
  const handleResetPassword = async () => {
    if (!token.trim()) {
      Alert.alert('Missing Token', 'Please paste the token from your email.');
      return;
    }
    if (newPassword.length < 6) {
      Alert.alert('Weak Password', 'Password must be at least 6 characters.');
      return;
    }
    if (newPassword !== confirmPassword) {
      Alert.alert('Mismatch', 'Passwords do not match.');
      return;
    }

    setLoading(true);
    try {
      const res = await api.post('/auth/reset_password.php', {
        token: token.trim(),
        password: newPassword,
      });
      if (res.data.success) {
        Alert.alert('Success', 'Your password has been reset.', [
          { text: 'Log In', onPress: () => navigation.navigate('Login') },
        ]);
      } else {
        Alert.alert('Error', res.data.message || 'Reset failed.');
      }
    } catch (err) {
      Alert.alert('Error', err.response?.data?.message || 'Network error. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  // ---------- Resend in stage 2 ----------
  const handleResend = async () => {
    setLoading(true);
    try {
      await api.post('/auth/forgot_password.php', { email: email.trim() });
      Alert.alert('Sent', 'A new token has been sent to your email.');
    } catch (err) {
      Alert.alert('Error', 'Could not resend. Try again in a moment.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.container}>
      <StatusBar barStyle="dark-content" />
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={{ flex: 1 }}
      >
        <ScrollView
          contentContainerStyle={styles.scroll}
          keyboardShouldPersistTaps="handled"
          showsVerticalScrollIndicator={false}
        >
          {/* Back button */}
          <TouchableOpacity
            onPress={() => navigation.goBack()}
            style={styles.backBtn}
            hitSlop={{ top: 12, bottom: 12, left: 12, right: 12 }}
          >
            <Ionicons name="arrow-back" size={22} color={COLORS.text} />
          </TouchableOpacity>

          {/* Icon + title */}
          <View style={styles.header}>
            <View style={styles.iconCircle}>
              <Ionicons name="key-outline" size={32} color={COLORS.primary} />
            </View>
            <Text style={styles.title}>Forgot Password?</Text>
            <Text style={styles.subtitle}>
              {stage === 1
                ? "Enter your email and we'll send you a reset token."
                : 'Enter the token from your email and choose a new password.'}
            </Text>
          </View>

          {/* Step indicator */}
          <View style={styles.stepsRow}>
            <View style={[styles.stepDot, stage >= 1 && styles.stepDotActive]}>
              <Text style={[styles.stepNum, stage >= 1 && styles.stepNumActive]}>1</Text>
            </View>
            <View style={[styles.stepLine, stage >= 2 && styles.stepLineActive]} />
            <View style={[styles.stepDot, stage >= 2 && styles.stepDotActive]}>
              <Text style={[styles.stepNum, stage >= 2 && styles.stepNumActive]}>2</Text>
            </View>
          </View>

          <View style={styles.formCard}>
            {stage === 1 ? (
              <>
                <Text style={styles.label}>Email Address</Text>
                <View style={styles.inputContainer}>
                  <Ionicons name="mail-outline" size={20} color={COLORS.muted} style={styles.inputIcon} />
                  <TextInput
                    style={styles.input}
                    placeholder="you@example.com"
                    placeholderTextColor={COLORS.muted}
                    value={email}
                    onChangeText={setEmail}
                    keyboardType="email-address"
                    autoCapitalize="none"
                    autoCorrect={false}
                    editable={!loading}
                  />
                </View>

                <TouchableOpacity
                  style={[styles.primaryBtn, loading && styles.disabledBtn]}
                  onPress={handleRequestToken}
                  disabled={loading}
                  activeOpacity={0.85}
                >
                  {loading ? (
                    <ActivityIndicator color="#fff" />
                  ) : (
                    <Text style={styles.primaryBtnText}>Send Reset Token</Text>
                  )}
                </TouchableOpacity>
              </>
            ) : (
              <>
                <Text style={styles.label}>Reset Token</Text>
                <View style={styles.inputContainer}>
                  <Ionicons name="key-outline" size={20} color={COLORS.muted} style={styles.inputIcon} />
                  <TextInput
                    style={styles.input}
                    placeholder="Paste token from email"
                    placeholderTextColor={COLORS.muted}
                    value={token}
                    onChangeText={setToken}
                    autoCapitalize="none"
                    autoCorrect={false}
                    editable={!loading}
                  />
                </View>

                <Text style={styles.label}>New Password</Text>
                <View style={styles.inputContainer}>
                  <Ionicons name="lock-closed-outline" size={20} color={COLORS.muted} style={styles.inputIcon} />
                  <TextInput
                    style={styles.input}
                    placeholder="At least 6 characters"
                    placeholderTextColor={COLORS.muted}
                    value={newPassword}
                    onChangeText={setNewPassword}
                    secureTextEntry={!showPassword}
                    editable={!loading}
                  />
                  <TouchableOpacity
                    accessibilityLabel={showPassword ? 'Hide password' : 'Show password'}
                    accessibilityRole="button"
                    onPress={() => setShowPassword(!showPassword)}
                    hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                  >
                    <Ionicons
                      name={showPassword ? 'eye-off-outline' : 'eye-outline'}
                      size={20}
                      color={COLORS.muted}
                    />
                  </TouchableOpacity>
                </View>

                <Text style={styles.label}>Confirm Password</Text>
                <View style={styles.inputContainer}>
                  <Ionicons name="lock-closed-outline" size={20} color={COLORS.muted} style={styles.inputIcon} />
                  <TextInput
                    style={styles.input}
                    placeholder="Re-enter password"
                    placeholderTextColor={COLORS.muted}
                    value={confirmPassword}
                    onChangeText={setConfirmPassword}
                    secureTextEntry={!showConfirmPassword}
                    editable={!loading}
                  />
                  <TouchableOpacity
                    accessibilityLabel={showConfirmPassword ? 'Hide password' : 'Show password'}
                    accessibilityRole="button"
                    onPress={() => setShowConfirmPassword((visible) => !visible)}
                    hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                  >
                    <Ionicons
                      name={showConfirmPassword ? 'eye-off-outline' : 'eye-outline'}
                      size={20}
                      color={COLORS.muted}
                    />
                  </TouchableOpacity>
                </View>

                <TouchableOpacity
                  style={[styles.primaryBtn, loading && styles.disabledBtn]}
                  onPress={handleResetPassword}
                  disabled={loading}
                  activeOpacity={0.85}
                >
                  {loading ? (
                    <ActivityIndicator color="#fff" />
                  ) : (
                    <Text style={styles.primaryBtnText}>Reset Password</Text>
                  )}
                </TouchableOpacity>

                <View style={styles.stage2Footer}>
                  <TouchableOpacity onPress={handleResend} disabled={loading}>
                    <Text style={styles.link}>Resend token</Text>
                  </TouchableOpacity>
                  <Text style={styles.dot}> • </Text>
                  <TouchableOpacity onPress={() => setStage(1)} disabled={loading}>
                    <Text style={styles.link}>Change email</Text>
                  </TouchableOpacity>
                </View>
              </>
            )}
          </View>

          {/* Back to login */}
          <TouchableOpacity
            style={styles.backToLogin}
            onPress={() => navigation.navigate('Login')}
          >
            <Ionicons name="arrow-back" size={16} color={COLORS.primary} />
            <Text style={styles.backToLoginText}>Back to Login</Text>
          </TouchableOpacity>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.bg },
  scroll: { flexGrow: 1, padding: 24 },

  backBtn: {
    width: 40, height: 40, borderRadius: 20,
    backgroundColor: COLORS.white,
    alignItems: 'center', justifyContent: 'center',
    marginBottom: 16,
    shadowColor: '#000', shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.05, shadowRadius: 4, elevation: 2,
  },

  header: { alignItems: 'center', marginBottom: 24 },
  iconCircle: {
    width: 72, height: 72, borderRadius: 36,
    backgroundColor: '#E3F2FD',
    alignItems: 'center', justifyContent: 'center',
    marginBottom: 14,
  },
  title: { fontSize: 24, fontWeight: '800', color: COLORS.text, textAlign: 'center' },
  subtitle: {
    fontSize: 14, color: COLORS.muted, textAlign: 'center',
    marginTop: 6, paddingHorizontal: 12, lineHeight: 20,
  },

  stepsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 20,
  },
  stepDot: {
    width: 32, height: 32, borderRadius: 16,
    backgroundColor: COLORS.border,
    alignItems: 'center', justifyContent: 'center',
  },
  stepDotActive: { backgroundColor: COLORS.primary },
  stepNum: { fontSize: 14, fontWeight: '700', color: COLORS.muted },
  stepNumActive: { color: '#fff' },
  stepLine: {
    width: 60, height: 3, backgroundColor: COLORS.border,
    marginHorizontal: 8, borderRadius: 2,
  },
  stepLineActive: { backgroundColor: COLORS.primary },

  formCard: {
    backgroundColor: COLORS.white,
    borderRadius: 20,
    padding: 24,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.06,
    shadowRadius: 16,
    elevation: 3,
  },

  label: {
    fontSize: 13, fontWeight: '600', color: COLORS.text,
    marginBottom: 6, marginLeft: 2,
  },
  inputContainer: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#F9FAFB',
    borderRadius: 12,
    paddingHorizontal: 14,
    marginBottom: 16,
    borderWidth: 1,
    borderColor: COLORS.border,
    height: 52,
  },
  inputIcon: { marginRight: 10 },
  input: { flex: 1, fontSize: 15, color: COLORS.text, paddingVertical: 0 },

  primaryBtn: {
    backgroundColor: COLORS.primary,
    height: 52, borderRadius: 12,
    alignItems: 'center', justifyContent: 'center',
    marginTop: 8,
    shadowColor: COLORS.primary,
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.25,
    shadowRadius: 8, elevation: 3,
  },
  disabledBtn: { opacity: 0.7 },
  primaryBtnText: { color: '#fff', fontSize: 16, fontWeight: '700' },

  stage2Footer: {
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
    marginTop: 18,
  },
  link: { color: COLORS.primary, fontSize: 14, fontWeight: '600' },
  dot: { color: COLORS.muted, fontSize: 14 },

  backToLogin: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 24,
    gap: 6,
  },
  backToLoginText: { color: COLORS.primary, fontSize: 14, fontWeight: '600' },
});