import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getSupervisorPeriod, updateSupervisorPeriod } from '../lib/api';

type Period = {
  period_id: number;
  internship_id: number;
  period_label: string;
  start_date: string;
  expected_end_date: string;
  status: 'pending' | 'done' | 'inactive';
  is_expired: boolean;
  has_started: boolean;
  completed_at: string | null;
  supervisor_comment: string | null;
  student_name: string;
  student_number: string;
  course: string | null;
  company_name: string;
  internship_title: string;
  internship_start: string;
  internship_end: string;
  internship_location: string | null;
  assignment_status: string;
};
const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318', green: '#4B816A' };

export default function SupervisorConfirmScreen() {
  const { periodId } = useLocalSearchParams<{ periodId?: string }>();
  const [period, setPeriod] = useState<Period | null>(null);
  const [comment, setComment] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const load = () => {
    if (!periodId || !Number.isFinite(Number(periodId))) {
      setError('Invalid supervision period.');
      setLoading(false);
      return;
    }
    setLoading(true);
    getSupervisorPeriod(Number(periodId))
      .then((response) => { setPeriod(response.period); setComment(response.period.supervisor_comment || ''); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load supervision period.'))
      .finally(() => setLoading(false));
  };
  useEffect(() => { load(); }, [periodId]);

  const submit = async (action: 'confirm' | 'reopen') => {
    if (!period) return;
    if (action === 'confirm' && comment.length > 2000) {
      setError('Comment must be 2000 characters or fewer.');
      return;
    }
    setSaving(true); setError(''); setMessage('');
    try {
      const response = await updateSupervisorPeriod(period.period_id, action, comment);
      setMessage(response.message);
      if (action === 'confirm') {
        router.replace({ pathname: '/supervisor-student', params: { internshipId: String(period.internship_id) } });
      } else {
        load();
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to update this supervision.');
    } finally {
      setSaving(false);
    }
  };

  return <SafeAreaView style={styles.safe}><KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Back</Text></Pressable>
      <Text style={styles.kicker}>SUPERVISION</Text><Text style={styles.title}>{period?.period_label || 'Confirm supervision'}</Text>
      {loading ? <Text style={styles.empty}>Loading supervision period...</Text> : null}
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {message ? <Text style={styles.message}>{message}</Text> : null}
      {period ? <>
        <View style={styles.card}>
          <Detail label="Student" value={`${period.student_name} · ${period.student_number}${period.course ? ` · ${period.course}` : ''}`} />
          <Detail label="Internship" value={period.internship_title} />
          <Detail label="Company" value={period.company_name} />
          <Detail label="Supervision period" value={`${period.start_date} to ${period.expected_end_date}`} />
          <Detail label="Internship dates" value={`${period.internship_start} to ${period.internship_end}`} />
          <Detail label="Location" value={period.internship_location} />
          <View style={styles.statusRow}><Text style={styles.label}>Status</Text><Text style={[styles.status, period.status === 'done' ? styles.done : period.is_expired ? styles.expired : styles.pending]}>{period.status === 'done' ? 'Confirmed' : period.status === 'inactive' ? 'Inactive — admin extension required' : period.is_expired ? 'Expired — admin extension required' : 'Pending'}</Text></View>
          {period.completed_at ? <Detail label="Confirmed on" value={period.completed_at} /> : null}
          {period.status === 'done' && period.supervisor_comment ? <Detail label="Your comment" value={period.supervisor_comment} /> : null}
        </View>
        {period.status === 'pending' && !period.is_expired && period.has_started ? <>
          <Text style={styles.label}>Supervisor comment (optional)</Text>
          <Text style={styles.hint}>Up to 2000 characters. The assigning administrator will be notified after confirmation.</Text>
          <TextInput accessibilityLabel="Supervisor comment" maxLength={2000} multiline onChangeText={setComment} placeholder="Notes about this supervision..." placeholderTextColor="#94A3B8" style={styles.textArea} textAlignVertical="top" value={comment} />
          <Text style={styles.counter}>{comment.length}/2000</Text>
          <Pressable accessibilityRole="button" disabled={saving} onPress={() => submit('confirm')} style={[styles.button, saving && styles.disabled]}><Text style={styles.buttonText}>{saving ? 'Saving...' : 'Confirm supervision'}</Text></Pressable>
        </> : period.status === 'pending' || period.status === 'inactive' ? <View style={styles.reopenCard}>
          <Text style={styles.reopenTitle}>{period.status === 'inactive' ? 'Supervision period inactive' : !period.has_started ? 'Supervision period has not started' : 'Confirmation period ended'}</Text>
          <Text style={styles.hint}>{period.status === 'inactive' ? 'Only an administrator can extend this supervision period.' : !period.has_started ? `Confirmation will be available on or after ${period.start_date}.` : 'This supervision was not confirmed before the scheduled end date. Contact an administrator if it still needs to be recorded.'}</Text>
        </View> : <View style={styles.reopenCard}>
          <Text style={styles.reopenTitle}>Need to correct something?</Text>
          <Text style={styles.hint}>Reopening clears the confirmation date and comment, and makes this supervision pending again.</Text>
          <Pressable accessibilityRole="button" disabled={saving} onPress={() => submit('reopen')} style={[styles.reopenButton, saving && styles.disabled]}><Text style={styles.reopenText}>{saving ? 'Saving...' : 'Reopen supervision'}</Text></Pressable>
        </View>}
      </> : null}
    </ScrollView>
  </KeyboardAvoidingView></SafeAreaView>;
}

function Detail({ label, value }: { label: string; value: string | null }) {
  if (!value) return null;
  return <View style={styles.detail}><Text style={styles.label}>{label}</Text><Text selectable style={styles.value}>{value}</Text></View>;
}
const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 18, paddingBottom: 38 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 18 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 },
  title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 6 },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 15, padding: 14 },
  detail: { borderBottomColor: colors.line, borderBottomWidth: 1, paddingVertical: 9 },
  label: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  value: { color: colors.ink, fontSize: 12, marginTop: 4 },
  statusRow: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', paddingTop: 10 },
  status: { fontSize: 11, fontWeight: '800' }, done: { color: colors.green }, pending: { color: colors.accent },
  expired: { color: colors.danger },
  hint: { color: colors.muted, fontSize: 11, lineHeight: 16, marginTop: 6 },
  textArea: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, color: colors.ink, fontSize: 13, minHeight: 120, marginTop: 10, padding: 12 },
  counter: { color: colors.muted, fontSize: 10, marginTop: 5, textAlign: 'right' },
  button: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 8, marginTop: 14, padding: 13 },
  buttonText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  disabled: { opacity: 0.6 },
  reopenCard: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 15, padding: 14 },
  reopenTitle: { color: colors.ink, fontSize: 13, fontWeight: '800' },
  reopenButton: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 8, marginTop: 12, padding: 12 },
  reopenText: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  error: { color: colors.danger, fontSize: 12, marginTop: 12 },
  message: { color: colors.green, fontSize: 12, marginTop: 12 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 12 },
});
