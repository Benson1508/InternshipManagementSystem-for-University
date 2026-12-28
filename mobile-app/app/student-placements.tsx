import { useEffect, useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentPlacements, submitStudentPlacement } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#D08770' };
type Placement = Record<string, string | number | null>;
type Form = { company_name: string; company_address: string };
type ScheduledPeriod = { start_date: string; end_date: string };
const initialForm: Form = { company_name: '', company_address: '' };
type Picked = { uri: string; name: string; mimeType?: string | null };

export default function StudentPlacementsScreen() {
  const [placements, setPlacements] = useState<Placement[]>([]);
  const [pending, setPending] = useState(false);
  const [canSubmit, setCanSubmit] = useState(false);
  const [scheduledPeriod, setScheduledPeriod] = useState<ScheduledPeriod | null>(null);
  const [form, setForm] = useState<Form>(initialForm);
  const [letter, setLetter] = useState<Picked | null>(null);
  const [error, setError] = useState('');
  const [loadError, setLoadError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);
  const load = () => getStudentPlacements().then((r) => { setPlacements(r.placements); setPending(r.pending); setCanSubmit(r.can_submit_placement); setScheduledPeriod(r.scheduled_period); setLoadError(''); }).catch((e) => setLoadError(e instanceof Error ? e.message : 'Unable to load placements.'));
  useEffect(() => { load(); }, []);
  const set = (key: keyof Form, value: string) => setForm((current) => ({ ...current, [key]: value }));
  const pickLetter = async () => { const result = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png'], copyToCacheDirectory: true }); if (!result.canceled && result.assets[0]) { const asset = result.assets[0]; setLetter({ uri: asset.uri, name: asset.name, mimeType: asset.mimeType }); } };
  const submit = async () => {
    if (form.company_name.trim().length < 2) { setError('Enter the host organization name.'); return; }
    if (!form.company_address.trim()) { setError('Enter the host organization address.'); return; }
    if (!letter) { setError('Attach the acceptance letter from your host organization.'); return; }
    setLoading(true); setError(''); setMessage('');
    try { const data = new FormData(); Object.entries(form).forEach(([key, value]) => data.append(key, value)); data.append('acceptance_letter', { uri: letter.uri, name: letter.name, type: letter.mimeType || 'application/octet-stream' } as unknown as Blob); const result = await submitStudentPlacement(data); setMessage(result.message); setForm(initialForm); setLetter(null); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Placement submission failed.'); }
    finally { setLoading(false); }
  };
  return <SafeAreaView style={styles.safe}><KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}><ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled"><Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Dashboard</Text></Pressable><Text style={styles.kicker}>PLACEMENT</Text><Text style={styles.title}>My placements</Text>
    {placements.map((item) => <View key={String(item.placement_id)} style={styles.card}><View style={styles.row}><Text style={styles.company}>{String(item.company_name)}</Text><Text style={styles.status}>{String(item.status)}</Text></View><Text style={styles.meta}>{item.academic_year ? `${String(item.academic_year)} · ${String(item.start_date)} to ${String(item.end_date)}` : 'Awaiting admin-scheduled internship dates'}</Text>{item.supervisor_name ? <Text style={styles.meta}>Supervisor: {String(item.supervisor_name)}</Text> : null}{item.admin_remarks ? <Text style={styles.remarks}>Admin remarks: {String(item.admin_remarks)}</Text> : null}</View>)}
    {loadError ? <Text style={styles.error}>{loadError}</Text> : pending ? <Text style={styles.notice}>A placement is already pending review. Wait for the decision before submitting another.</Text> : !canSubmit ? <Text style={styles.notice}>Your placement has already been approved. Contact an administrator if you need to submit a replacement.</Text> : <View style={styles.panel}><Text style={styles.sectionTitle}>Submit a placement</Text><Text style={styles.hint}>Enter the host organization name and address, then attach its acceptance letter.</Text>{scheduledPeriod ? <Text style={styles.meta}>Scheduled period: {scheduledPeriod.start_date} to {scheduledPeriod.end_date}</Text> : <Text style={styles.notice}>No period is scheduled yet. You can still submit; administrators will add the internship dates when they schedule it.</Text>}<Field label="Organization name" value={form.company_name} onChangeText={(v) => set('company_name', v)} /><Field label="Organization address" value={form.company_address} onChangeText={(v) => set('company_address', v)} /><Pressable onPress={pickLetter} style={styles.file}><Text style={styles.filePlus}>＋</Text><Text style={styles.fileName}>{letter?.name || 'Choose acceptance letter · max 5 MB'}</Text></Pressable>{error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.message}>{message}</Text> : null}<Pressable disabled={loading} onPress={submit} style={styles.submit}><Text style={styles.submitText}>{loading ? 'Submitting...' : 'Submit placement'}</Text></Pressable></View>}
  </ScrollView></KeyboardAvoidingView></SafeAreaView>;
}
function Field({ label, value, onChangeText }: { label: string; value: string; onChangeText: (value: string) => void }) { return <View><Text style={styles.label}>{label}</Text><TextInput value={value} onChangeText={onChangeText} autoCapitalize="none" style={styles.input} placeholderTextColor="#94A3B8" /></View>; }
const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 18, paddingBottom: 40 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 5 }, card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 10, padding: 13 }, row: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, company: { color: colors.ink, fontSize: 13, fontWeight: '800' }, status: { color: colors.accent, fontSize: 10, fontWeight: '800', textTransform: 'capitalize' }, meta: { color: colors.muted, fontSize: 11, marginTop: 5 }, remarks: { color: colors.danger, fontSize: 11, lineHeight: 17, marginTop: 8 }, notice: { backgroundColor: '#FFF4DA', borderRadius: 8, color: '#795E1D', fontSize: 12, lineHeight: 18, marginTop: 15, padding: 12 }, panel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 16, padding: 14 }, sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' }, hint: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 5 }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 5, marginTop: 13 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 10 }, file: { alignItems: 'center', backgroundColor: '#F8F4ED', borderRadius: 7, flexDirection: 'row', marginTop: 14, padding: 12 }, filePlus: { color: colors.accent, fontSize: 20, marginRight: 8 }, fileName: { color: colors.ink, flex: 1, fontSize: 11 }, error: { color: colors.danger, fontSize: 12, marginTop: 12 }, message: { color: '#4B816A', fontSize: 12, marginTop: 12 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 15, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' } });
