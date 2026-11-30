import { useEffect, useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentReports, submitStudentReport } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#D08770', success: '#7FB69E' };
type StudentReport = Record<string, string | number | null>;
type Internship = Record<string, string | number>;
type Picked = { uri: string; name: string; mimeType?: string | null; size?: number | null };

export default function StudentReportsScreen() {
  const [reports, setReports] = useState<StudentReport[]>([]);
  const [internships, setInternships] = useState<Internship[]>([]);
  const [internshipId, setInternshipId] = useState(0);
  const [title, setTitle] = useState('');
  const [reportType, setReportType] = useState('mid');
  const [file, setFile] = useState<Picked | null>(null);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);

  const load = () => getStudentReports().then((response) => { setReports(response.reports); setInternships(response.internships); setInternshipId((current) => current || Number(response.internships[0]?.internship_id || 0)); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load reports.'));
  useEffect(() => { load(); }, []);
  const pick = async () => {
    const result = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png'], copyToCacheDirectory: true });
    if (!result.canceled && result.assets[0]) { const asset = result.assets[0]; setFile({ uri: asset.uri, name: asset.name, mimeType: asset.mimeType, size: asset.size }); }
  };
  const submit = async () => {
    if (!internshipId || title.trim().length < 5 || !file) { setError('Select an active internship, enter a title of at least 5 characters, and attach the report.'); return; }
    setLoading(true); setError(''); setMessage('');
    try {
      const response = await submitStudentReport({ internship_id: internshipId, title: title.trim(), report_type: reportType }, { uri: file.uri, name: file.name, mimeType: file.mimeType }); setMessage(response.message); setTitle(''); setFile(null); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Report submission failed.'); }
    finally { setLoading(false); }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Dashboard</Text></Pressable>
        <Text style={styles.kicker}>STUDENT RECORDS</Text><Text style={styles.title}>Reports</Text>
        {internships.length ? <View style={styles.panel}>
          <Text style={styles.sectionTitle}>Submit a report</Text>
          <Text style={styles.label}>Active internship</Text>
          <View style={styles.internships}>{internships.map((item) => <Pressable key={String(item.internship_id)} onPress={() => setInternshipId(Number(item.internship_id))} style={[styles.choice, internshipId === Number(item.internship_id) && styles.choiceSelected]}><Text style={styles.choiceText}>{String(item.title)} · {String(item.company_name)}</Text></Pressable>)}</View>
          <Text style={styles.label}>Report title</Text><TextInput value={title} onChangeText={setTitle} placeholder="e.g. Mid-internship report" placeholderTextColor="#94A3B8" style={styles.input}/>
          <Text style={styles.label}>Report type</Text><View style={styles.typeRow}>{[['mid','Mid'],['final','Final'],['other','Other']].map(([key, label]) => <Pressable key={key} onPress={() => setReportType(key)} style={[styles.typeButton, reportType === key && styles.choiceSelected]}><Text style={styles.choiceText}>{label}</Text></Pressable>)}</View>
          <Pressable onPress={pick} style={styles.fileButton}><Text style={styles.fileGlyph}>＋</Text><Text style={styles.fileText}>{file?.name || 'Choose report file (PDF, DOC, DOCX, JPG, PNG · max 5 MB)'}</Text></Pressable>
          {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.success}>{message}</Text> : null}
          <Pressable disabled={loading} onPress={submit} style={styles.submit}><Text style={styles.submitText}>{loading ? 'Uploading...' : 'Submit report'}</Text></Pressable>
        </View> : <Text style={styles.empty}>Reports can be submitted after your internship is active.</Text>}
        <Text style={styles.sectionTitle}>Submission history</Text>
        {reports.map((report) => <View key={String(report.report_id)} style={styles.report}><View style={styles.reportTop}><Text style={styles.reportTitle}>{String(report.title)}</Text><Text style={[styles.badge, report.status === 'reviewed' ? styles.reviewed : null]}>{String(report.status)}</Text></View><Text style={styles.reportMeta}>{String(report.internship_title)} · {String(report.company_name)}</Text><Text style={styles.reportMeta}>{String(report.report_type || 'Report')} · {String(report.submission_date)}</Text>{report.admin_remarks ? <Text style={styles.remarks}>Admin: {String(report.admin_remarks)}</Text> : null}</View>)}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 18, paddingBottom: 35 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, panel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 17, padding: 15 }, sectionTitle: { color: colors.ink, fontSize: 16, fontWeight: '800', marginBottom: 10, marginTop: 22 }, label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 7, marginTop: 13 }, internships: { gap: 6 }, choice: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, padding: 10 }, choiceSelected: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, choiceText: { color: colors.ink, fontSize: 11, fontWeight: '600' }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 11 }, typeRow: { flexDirection: 'row', gap: 7 }, typeButton: { alignItems: 'center', borderColor: colors.line, borderRadius: 7, borderWidth: 1, flex: 1, padding: 10 }, fileButton: { alignItems: 'center', backgroundColor: '#F8F4ED', borderRadius: 7, flexDirection: 'row', marginTop: 14, padding: 12 }, fileGlyph: { color: colors.accent, fontSize: 20, marginRight: 10 }, fileText: { color: colors.ink, flex: 1, fontSize: 11 }, error: { color: colors.danger, fontSize: 12, marginTop: 12 }, success: { color: '#4B816A', fontSize: 12, marginTop: 12 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 15, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, empty: { color: colors.muted, fontSize: 12, marginTop: 18 }, report: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 9, padding: 13 }, reportTop: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, reportTitle: { color: colors.ink, flex: 1, fontSize: 13, fontWeight: '800' }, badge: { color: '#9A741D', fontSize: 10, fontWeight: '800', textTransform: 'capitalize' }, reviewed: { color: '#4B816A' }, reportMeta: { color: colors.muted, fontSize: 11, marginTop: 5 }, remarks: { color: colors.ink, fontSize: 11, lineHeight: 17, marginTop: 8 } });
