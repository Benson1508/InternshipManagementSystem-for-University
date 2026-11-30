import { useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import { router } from 'expo-router';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { importAdminSupervisors } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#B42318', success: '#2D6B56' };
type SelectedFile = { uri: string; name: string; mimeType?: string | null; size?: number; file?: Blob };
type ImportResult = { message: string; row_count: number; ready_count: number; imported_count: number; skipped_count: number; emails_sent: number; emails_failed: number; results: { full_name: string; email: string; email_sent: boolean; temporary_password: string | null }[] };

export default function AdminSupervisorsImportScreen() {
  const [file, setFile] = useState<SelectedFile | null>(null);
  const [result, setResult] = useState<ImportResult | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const chooseFile = async () => {
    setError('');
    const selection = await DocumentPicker.getDocumentAsync({
      type: [
        'text/csv',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
      ],
      copyToCacheDirectory: true,
    });
    if (!selection.canceled && selection.assets[0]) {
      const asset = selection.assets[0];
      setFile({ uri: asset.uri, name: asset.name, mimeType: asset.mimeType, size: asset.size, file: asset.file });
      setResult(null);
    }
  };

  const upload = async () => {
    if (!file) {
      setError('Choose a supervisor roster file first.');
      return;
    }
    if (file.size !== undefined && file.size > 5 * 1024 * 1024) {
      setError('File is larger than 5 MB.');
      return;
    }
    setLoading(true);
    setError('');
    setResult(null);
    try {
      setResult(await importAdminSupervisors(file));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Supervisor import failed.');
    } finally {
      setLoading(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content}>
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>Back to admin management</Text></Pressable>
      <Text style={styles.kicker}>ADMIN MANAGEMENT</Text>
      <Text style={styles.title}>Bulk upload lecturers / supervisors</Text>
      <Text style={styles.subtitle}>Select a CSV, XLS, XLSX, or DOCX lecturer/supervisor roster. Temporary passwords are emailed to the addresses in the file.</Text>

      <View style={styles.section}>
        <Text style={styles.label}>Supervisor roster</Text>
        <Pressable accessibilityRole="button" onPress={chooseFile} style={styles.fileButton}>
          <Text style={styles.fileButtonText}>{file?.name || 'Choose roster file'}</Text>
        </Pressable>
        <Text style={styles.note}>Maximum file size: 5 MB. Required columns: Full Name and Email.</Text>
        {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
        <Pressable accessibilityRole="button" disabled={loading} onPress={upload} style={[styles.submit, loading && styles.disabled]}>
          <Text style={styles.submitText}>{loading ? 'Importing supervisors...' : 'Import supervisors'}</Text>
        </Pressable>
      </View>

      {result ? <View style={styles.resultSection}>
        <Text style={styles.resultTitle}>{result.imported_count} supervisor{result.imported_count === 1 ? '' : 's'} imported</Text>
        <Text style={styles.resultSummary}>{result.emails_sent} password email{result.emails_sent === 1 ? '' : 's'} sent; {result.emails_failed} failed. {result.skipped_count} row{result.skipped_count === 1 ? '' : 's'} skipped.</Text>
        {result.results.map((item) => <View key={item.email} style={styles.resultRow}>
          <View style={styles.resultCopy}><Text style={styles.name}>{item.full_name}</Text><Text style={styles.email}>{item.email}</Text></View>
          <Text style={[styles.delivery, item.email_sent ? styles.sent : styles.failed]}>{item.email_sent ? 'Sent' : 'Failed'}</Text>
          {!item.email_sent && item.temporary_password ? <Text selectable style={styles.password}>{item.temporary_password}</Text> : null}
        </View>)}
        {result.emails_failed > 0 ? <Text style={styles.fallback}>Temporary passwords are shown only for failed email deliveries. Share them with the intended supervisors securely.</Text> : null}
      </View> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 12, fontWeight: '700' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 20 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 5 },
  subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 7 },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 18, padding: 14 },
  label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 7 },
  fileButton: { alignItems: 'center', borderColor: colors.line, borderRadius: 7, borderWidth: 1, justifyContent: 'center', minHeight: 46, paddingHorizontal: 11 },
  fileButtonText: { color: colors.ink, fontSize: 12, fontWeight: '600' },
  note: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 8 },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 10 },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 15, paddingVertical: 12 },
  submitText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  disabled: { opacity: 0.6 },
  resultSection: { marginTop: 22 },
  resultTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  resultSummary: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 5 },
  resultRow: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', gap: 10, minHeight: 58, paddingHorizontal: 12 },
  resultCopy: { flex: 1 },
  name: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  email: { color: colors.muted, fontSize: 10, marginTop: 3 },
  delivery: { fontSize: 10, fontWeight: '800' },
  password: { color: colors.ink, fontFamily: 'monospace', fontSize: 10, marginLeft: 8 },
  sent: { color: colors.success },
  failed: { color: colors.danger },
  fallback: { color: colors.danger, fontSize: 11, lineHeight: 17, marginTop: 10 },
});