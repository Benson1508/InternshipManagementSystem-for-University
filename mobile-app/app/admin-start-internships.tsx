import { useEffect, useState } from 'react';
import { Alert, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { AdminPendingInternshipOptions, getAdminPendingInternshipOptions, startAdminPendingInternships } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#B42318', warning: '#9A6B18', success: '#2D6B56' };
type Schedule = { internship_start: string; internship_end: string; p1_start: string; p1_end: string; p2_start: string; p2_end: string };
const emptySchedule: Schedule = { internship_start: '', internship_end: '', p1_start: '', p1_end: '', p2_start: '', p2_end: '' };

export default function AdminStartInternshipsScreen() {
  const [options, setOptions] = useState<AdminPendingInternshipOptions>({ pending_count: 0, unassigned_count: 0, cycles: [] });
  const [schedule, setSchedule] = useState(emptySchedule);
  const [cycleId, setCycleId] = useState(0);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const refresh = async () => {
    try {
      setOptions(await getAdminPendingInternshipOptions());
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to load pending internships.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    getAdminPendingInternshipOptions()
      .then(setOptions)
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load pending internships.'))
      .finally(() => setLoading(false));
  }, []);

  const updateSchedule = (field: keyof Schedule, value: string) => {
    setSchedule((current) => ({ ...current, [field]: value }));
  };

  const selectCycle = (selectedId: number) => {
    setCycleId(selectedId);
    if (selectedId === 0) {
      setSchedule((current) => ({ ...current, internship_start: '', internship_end: '' }));
      return;
    }
    const cycle = options.cycles.find((item) => item.cycle_id === selectedId);
    if (cycle) {
      setSchedule((current) => ({
        ...current,
        internship_start: cycle.start_date,
        internship_end: cycle.end_date,
      }));
    }
  };

  const start = async () => {
    setError('');
    setMessage('');
    const missing = Object.entries(schedule).some(([, value]) => !value.trim());
    if (missing) {
      setError('Enter all six internship and supervision dates.');
      return;
    }
    setSaving(true);
    try {
      const response = await startAdminPendingInternships({
        ...schedule,
        ...(cycleId > 0 ? { cycle_id: cycleId } : {}),
      });
      setMessage(response.message);
      setCycleId(0);
      setSchedule(emptySchedule);
      await refresh();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to start pending internships.');
    } finally {
      setSaving(false);
    }
  };

  const confirmStart = () => {
    Alert.alert(
      'Start pending internships?',
      `${options.pending_count} pending internship(s) will be set to in progress using this schedule.`,
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Start internships', onPress: () => { void start(); } },
      ],
    );
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>Back to internships</Text></Pressable>
      <Text style={styles.kicker}>ADMIN MANAGEMENT</Text>
      <Text style={styles.title}>Start pending internships</Text>
      <Text style={styles.subtitle}>Apply one internship and supervision schedule to every pending internship in your admin scope, like the website batch-start tool.</Text>

      <View style={styles.summary}>
        <Text style={styles.count}>{loading ? '…' : options.pending_count.toLocaleString()}</Text>
        <Text style={styles.summaryLabel}>pending internships in scope</Text>
        {options.unassigned_count > 0 ? <Text style={styles.warning}>{options.unassigned_count} have no active supervisor and will start without supervision periods.</Text> : null}
      </View>

      {options.cycles.length ? <View style={styles.section}>
        <Text style={styles.label}>Annual cycle (optional)</Text>
        <View style={styles.cycles}>
          <Pressable accessibilityRole="button" accessibilityState={{ selected: cycleId === 0 }} onPress={() => selectCycle(0)} style={[styles.cycle, cycleId === 0 && styles.cycleSelected]}>
            <Text style={[styles.cycleText, cycleId === 0 && styles.cycleTextSelected]}>All pending</Text>
          </Pressable>
          {options.cycles.map((cycle) => <Pressable key={cycle.cycle_id} accessibilityRole="button" accessibilityState={{ selected: cycleId === cycle.cycle_id }} onPress={() => selectCycle(cycle.cycle_id)} style={[styles.cycle, cycleId === cycle.cycle_id && styles.cycleSelected]}>
            <Text style={[styles.cycleText, cycleId === cycle.cycle_id && styles.cycleTextSelected]}>{cycle.academic_year} · Year {cycle.target_year_of_study}</Text>
          </Pressable>)}
        </View>
      </View> : null}

      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Internship dates</Text>
        <DateField label="Start date" value={schedule.internship_start} onChange={(value) => updateSchedule('internship_start', value)} />
        <DateField label="End date" value={schedule.internship_end} onChange={(value) => updateSchedule('internship_end', value)} />
      </View>
      <View style={styles.section}>
        <Text style={styles.sectionTitle}>First supervision period</Text>
        <DateField label="Start date" value={schedule.p1_start} onChange={(value) => updateSchedule('p1_start', value)} />
        <DateField label="End date" value={schedule.p1_end} onChange={(value) => updateSchedule('p1_end', value)} />
      </View>
      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Second supervision period</Text>
        <DateField label="Start date" value={schedule.p2_start} onChange={(value) => updateSchedule('p2_start', value)} />
        <DateField label="End date" value={schedule.p2_end} onChange={(value) => updateSchedule('p2_end', value)} />
      </View>

      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {message ? <Text style={styles.message}>{message}</Text> : null}
      <Pressable accessibilityRole="button" disabled={saving || loading || options.pending_count === 0} onPress={confirmStart} style={[styles.submit, (saving || loading || options.pending_count === 0) && styles.disabled]}>
        <Text style={styles.submitText}>{saving ? 'Starting internships...' : `Start all ${options.pending_count} pending internships`}</Text>
      </Pressable>
    </ScrollView>
  </SafeAreaView>;
}

function DateField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  return <View style={styles.dateField}>
    <Text style={styles.label}>{label} (YYYY-MM-DD)</Text>
    <TextInput autoCapitalize="none" maxLength={10} onChangeText={onChange} placeholder="2026-01-31" placeholderTextColor="#94A3B8" style={styles.input} value={value} />
  </View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 12, fontWeight: '700' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 20 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 5 },
  subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 7 },
  summary: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 16, padding: 14 },
  count: { color: colors.ink, fontSize: 24, fontWeight: '800' },
  summaryLabel: { color: colors.muted, fontSize: 11, marginTop: 3 },
  warning: { color: colors.warning, fontSize: 11, lineHeight: 16, marginTop: 8 },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 12, padding: 14 },
  sectionTitle: { color: colors.ink, fontSize: 13, fontWeight: '800', marginBottom: 5 },
  label: { color: colors.muted, fontSize: 10, fontWeight: '700', marginBottom: 5, marginTop: 7 },
  dateField: { marginTop: 2 },
  input: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, paddingHorizontal: 10, paddingVertical: 9 },
  cycles: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 },
  cycle: { borderColor: colors.line, borderRadius: 16, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 7 },
  cycleSelected: { backgroundColor: colors.accent, borderColor: colors.accent },
  cycleText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  cycleTextSelected: { color: colors.white },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 10 },
  message: { backgroundColor: '#E7F2EB', borderRadius: 7, color: colors.success, fontSize: 11, lineHeight: 16, marginTop: 10, padding: 10 },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 16, paddingVertical: 12 },
  submitText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  disabled: { opacity: 0.6 },
});
