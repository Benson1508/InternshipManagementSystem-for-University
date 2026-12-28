import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentLogbooks, saveStudentLogbookDraft } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B45F4B', success: '#4B816A' };
type Internship = Record<string, string | number>;

export default function StudentLogbooksScreen() {
  const [internships, setInternships] = useState<Internship[]>([]);
  const [drafts, setDrafts] = useState<Array<Record<string, string | number | object>>>([]);
  const [internshipId, setInternshipId] = useState(0);
  const [week, setWeek] = useState('1');
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));
  const [activities, setActivities] = useState('');
  const [learning, setLearning] = useState('');
  const [challenges, setChallenges] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const load = () => getStudentLogbooks().then((r) => { setInternships(r.internships as Internship[]); setDrafts(r.drafts); setInternshipId((current) => current || Number(r.internships[0]?.internship_id || 0)); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load logbooks.'));
  useEffect(() => { load(); }, []);
  const save = async () => {
    setError(''); setMessage('');
    const weekNumber = Number(week);
    if (!internshipId || weekNumber < 1 || weekNumber > 60 || !activities.trim()) { setError('Select an internship, enter a valid week, and record at least one response.'); return; }
    try {
      const result = await saveStudentLogbookDraft({ internship_id: internshipId, week_number: weekNumber, record_date: date, payload: { activities: activities.trim(), learning: learning.trim(), challenges: challenges.trim() } });
      setMessage(result.message); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to save logbook draft.'); }
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><Text style={styles.title}>Weekly Logbook</Text></View>
    <ScrollView contentContainerStyle={styles.content}>
      {internships.length === 0 ? <Text style={styles.empty}>Logbooks can be used while an internship is active and supervised.</Text> : null}
      {internships.map((item) => <Pressable key={String(item.internship_id)} onPress={() => setInternshipId(Number(item.internship_id))} style={[styles.choice, internshipId === Number(item.internship_id) && styles.choiceActive]}><Text style={styles.choiceText}>{String(item.title)} · {String(item.company_name)}</Text></Pressable>)}
      <Text style={styles.label}>Week number</Text><TextInput value={week} onChangeText={setWeek} keyboardType="number-pad" style={styles.input} />
      <Text style={styles.label}>Record date (YYYY-MM-DD)</Text><TextInput value={date} onChangeText={setDate} style={styles.input} />
      <Text style={styles.label}>Activities completed</Text><TextInput value={activities} onChangeText={setActivities} multiline numberOfLines={5} style={[styles.input, styles.textArea]} />
      <Text style={styles.label}>Learning and skills</Text><TextInput value={learning} onChangeText={setLearning} multiline numberOfLines={4} style={[styles.input, styles.textArea]} />
      <Text style={styles.label}>Challenges and next steps</Text><TextInput value={challenges} onChangeText={setChallenges} multiline numberOfLines={4} style={[styles.input, styles.textArea]} />
      {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.message}>{message}</Text> : null}
      <Pressable onPress={save} style={styles.submit}><Text style={styles.submitText}>Save draft</Text></Pressable>
      <Text style={styles.section}>Saved drafts</Text>
      {drafts.map((draft) => <View key={String(draft.draft_id)} style={styles.card}><Text style={styles.cardTitle}>Week {String(draft.week_number)} · {String(draft.record_date)}</Text><Text style={styles.meta}>Updated {String(draft.updated_at)}</Text></View>)}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 }, back: { color: colors.accent, fontSize: 32, marginRight: 12 }, title: { color: colors.ink, fontSize: 20, fontWeight: '800' }, content: { padding: 16, paddingBottom: 35 },
  empty: { color: colors.muted, fontSize: 12, lineHeight: 18, marginBottom: 10 }, choice: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginBottom: 6, padding: 10 }, choiceActive: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, choiceText: { color: colors.ink, fontSize: 11, fontWeight: '700' }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6, marginTop: 10 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 11 }, textArea: { minHeight: 95, textAlignVertical: 'top' }, error: { color: colors.danger, fontSize: 12, marginTop: 10 }, message: { color: colors.success, fontSize: 12, marginTop: 10 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 12, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, section: { color: colors.ink, fontSize: 16, fontWeight: '800', marginBottom: 10, marginTop: 20 }, card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 8, padding: 12 }, cardTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' }, meta: { color: colors.muted, fontSize: 10, marginTop: 4 },
});
