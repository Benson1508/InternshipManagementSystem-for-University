import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentAttendance, submitStudentAttendanceRequest } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B45F4B', success: '#4B816A' };
type RecordItem = Record<string, string | number | null>;

export default function StudentAttendanceScreen() {
  const [summary, setSummary] = useState<Record<string, number>>({});
  const [records, setRecords] = useState<RecordItem[]>([]);
  const [requests, setRequests] = useState<RecordItem[]>([]);
  const [date, setDate] = useState('');
  const [type, setType] = useState<'excused'|'time_correction'>('excused');
  const [note, setNote] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const load = () => getStudentAttendance().then((r) => { setSummary(r.summary); setRecords(r.records); setRequests(r.requests); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load attendance.'));
  useEffect(() => { load(); }, []);
  const submit = async () => {
    setError(''); setMessage('');
    if (!date || note.trim().length < 5) { setError('Provide a date and explanation.'); return; }
    try {
      const result = await submitStudentAttendanceRequest({ attendance_date: date, request_type: type, request_note: note.trim() });
      setMessage(result.message); setNote(''); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to submit attendance request.'); }
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><Text style={styles.title}>Attendance</Text></View>
    <ScrollView contentContainerStyle={styles.content}>
      <View style={styles.summaryRow}>
        <View style={styles.stat}><Text style={styles.statValue}>{summary.full_days || 0}</Text><Text style={styles.statLabel}>Full days</Text></View>
        <View style={styles.stat}><Text style={styles.statValue}>{summary.half_days || 0}</Text><Text style={styles.statLabel}>Half days</Text></View>
        <View style={styles.stat}><Text style={styles.statValue}>{summary.needs_review || 0}</Text><Text style={styles.statLabel}>Needs review</Text></View>
      </View>
      <Text style={styles.section}>Request absence or correction</Text>
      <Text style={styles.label}>Attendance date (YYYY-MM-DD)</Text><TextInput value={date} onChangeText={setDate} style={styles.input} placeholder="2026-12-19" placeholderTextColor="#94A3B8" />
      <View style={styles.types}><Pressable onPress={() => setType('excused')} style={[styles.type, type === 'excused' && styles.typeActive]}><Text style={styles.typeText}>Request excused</Text></Pressable><Pressable onPress={() => setType('time_correction')} style={[styles.type, type === 'time_correction' && styles.typeActive]}><Text style={styles.typeText}>Request correction</Text></Pressable></View>
      <Text style={styles.label}>Explanation</Text><TextInput value={note} onChangeText={setNote} style={[styles.input, styles.textArea]} multiline numberOfLines={4} placeholderTextColor="#94A3B8" placeholder="Explain the absence or correction" />
      {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.message}>{message}</Text> : null}
      <Pressable onPress={submit} style={styles.submit}><Text style={styles.submitText}>Submit request</Text></Pressable>
      <Text style={styles.section}>Recent records</Text>
      {records.map((record) => <View key={String(record.attendance_date)} style={styles.card}><Text style={styles.cardTitle}>{String(record.attendance_date)}</Text><Text style={styles.meta}>Status: {String(record.status)} · Check-in: {String(record.check_in_at || '-')} · Check-out: {String(record.check_out_at || '-')}</Text>{record.review_note ? <Text style={styles.meta}>Review: {String(record.review_note)}</Text> : null}</View>)}
      {requests.length > 0 ? <><Text style={styles.section}>My requests</Text>{requests.map((request) => <View key={String(request.request_id)} style={styles.card}><Text style={styles.cardTitle}>{String(request.attendance_date)} · {String(request.request_type).replace('_',' ')}</Text><Text style={styles.meta}>Status: {String(request.status)}{request.review_note ? ` · ${String(request.review_note)}` : ''}</Text></View>)}</> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 }, back: { color: colors.accent, fontSize: 32, marginRight: 12 }, title: { color: colors.ink, fontSize: 20, fontWeight: '800' }, content: { padding: 16, paddingBottom: 35 },
  summaryRow: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', justifyContent: 'space-around', paddingVertical: 15 }, stat: { alignItems: 'center', flex: 1 }, statValue: { color: colors.ink, fontSize: 21, fontWeight: '800' }, statLabel: { color: colors.muted, fontSize: 10, marginTop: 3 }, section: { color: colors.ink, fontSize: 16, fontWeight: '800', marginBottom: 10, marginTop: 20 }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6, marginTop: 10 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 11 }, textArea: { minHeight: 90, textAlignVertical: 'top' }, types: { flexDirection: 'row', gap: 7, marginTop: 10 }, type: { borderColor: colors.line, borderRadius: 7, borderWidth: 1, flex: 1, padding: 10 }, typeActive: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, typeText: { color: colors.ink, fontSize: 10, fontWeight: '700', textAlign: 'center' }, error: { color: colors.danger, fontSize: 12, marginTop: 10 }, message: { color: colors.success, fontSize: 12, marginTop: 10 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 12, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 8, padding: 12 }, cardTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' }, meta: { color: colors.muted, fontSize: 10, lineHeight: 16, marginTop: 5 },
});
