import { useEffect, useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import { router } from 'expo-router';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { AdminStudentImportResponse, AdminStudentImportRow, getAdminManageOptions, importAdminStudents } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#B42318', success: '#2D6B56' };
type SelectedFile = { uri: string; name: string; mimeType?: string | null; size?: number; file?: Blob };
type FacultyOption = { faculty_id: number; faculty_name: string };

export default function AdminStudentsImportScreen() {
  const [file, setFile] = useState<SelectedFile | null>(null);
  const [faculties, setFaculties] = useState<FacultyOption[]>([]);
  const [defaultFacultyId, setDefaultFacultyId] = useState(0);
  const [preview, setPreview] = useState<AdminStudentImportResponse | null>(null);
  const [result, setResult] = useState<AdminStudentImportResponse | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    getAdminManageOptions()
      .then((response) => setFaculties(response.faculties.map((faculty) => ({
        faculty_id: Number(faculty.faculty_id),
        faculty_name: String(faculty.faculty_name),
      }))))
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load faculty options.'));
  }, []);

  const chooseFile = async () => {
    setError('');
    const selection = await DocumentPicker.getDocumentAsync({
      type: [
        'text/csv',
        'text/comma-separated-values',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      ],
      copyToCacheDirectory: true,
    });
    if (!selection.canceled && selection.assets[0]) {
      const asset = selection.assets[0];
      setFile({ uri: asset.uri, name: asset.name, mimeType: asset.mimeType, size: asset.size, file: asset.file });
      setPreview(null);
      setResult(null);
    }
  };

  const upload = async (action: 'preview' | 'import') => {
    if (!file) {
      setError('Choose a student CSV or Excel file first.');
      return;
    }
    if (!/\.(csv|xlsx|xls)$/i.test(file.name)) {
      setError('Choose a CSV or Excel workbook (.xlsx or .xls).');
      return;
    }
    if (file.size !== undefined && file.size > 5 * 1024 * 1024) {
      setError('File is larger than 5 MB.');
      return;
    }
    setLoading(true);
    setError('');
    try {
      const response = await importAdminStudents(file, defaultFacultyId, action);
      if (action === 'preview') {
        setPreview(response);
        setResult(null);
      } else {
        setResult(response);
        setPreview(null);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Student import failed.');
    } finally {
      setLoading(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>Back to admin management</Text></Pressable>
      <Text style={styles.kicker}>ADMIN MANAGEMENT</Text>
      <Text style={styles.title}>Bulk upload students</Text>
      <Text style={styles.subtitle}>Upload a CSV or Excel roster, review the rows, then confirm the import. Excel data must be on the first worksheet and contain values rather than formulas. Passwords are emailed to students and shown below once for your records.</Text>

      <View style={styles.section}>
        <Text style={styles.label}>Student roster file</Text>
        <Pressable accessibilityRole="button" onPress={chooseFile} style={styles.fileButton}>
          <Text numberOfLines={1} style={styles.fileButtonText}>{file?.name || 'Choose CSV or Excel file'}</Text>
        </Pressable>
        <Text style={styles.note}>CSV, XLSX and XLS supported. Maximum 5 MB and 500 rows. Required columns: Full Name, Email, Student Number, Registration Number, Course and Phone. Add Faculty, or choose a default faculty below. Keep student numbers and phone cells as text or format them to preserve leading zeroes.</Text>
        {faculties.length ? <>
          <Text style={styles.label}>Default faculty</Text>
          <View style={styles.faculties}>
            <Pressable accessibilityRole="button" accessibilityState={{ selected: defaultFacultyId === 0 }} onPress={() => { setDefaultFacultyId(0); setPreview(null); }} style={[styles.faculty, defaultFacultyId === 0 && styles.facultySelected]}>
              <Text style={[styles.facultyText, defaultFacultyId === 0 && styles.facultyTextSelected]}>Use file column</Text>
            </Pressable>
            {faculties.map((faculty) => <Pressable key={faculty.faculty_id} accessibilityRole="button" accessibilityState={{ selected: defaultFacultyId === faculty.faculty_id }} onPress={() => { setDefaultFacultyId(faculty.faculty_id); setPreview(null); }} style={[styles.faculty, defaultFacultyId === faculty.faculty_id && styles.facultySelected]}>
              <Text style={[styles.facultyText, defaultFacultyId === faculty.faculty_id && styles.facultyTextSelected]}>{faculty.faculty_name}</Text>
            </Pressable>)}
          </View>
        </> : null}
        {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
        <Pressable accessibilityRole="button" disabled={loading} onPress={() => upload('preview')} style={[styles.submit, loading && styles.disabled]}>
          <Text style={styles.submitText}>{loading ? 'Checking roster...' : 'Preview roster'}</Text>
        </Pressable>
      </View>

      {preview ? <View style={styles.resultSection}>
        <Text style={styles.resultTitle}>Roster preview</Text>
        <Text style={styles.resultSummary}>{preview.ready_count} ready · {preview.error_count || 0} with errors · {preview.row_count} total rows</Text>
        {(preview.rows || []).map((row: AdminStudentImportRow) => <View key={row.line_number} style={styles.previewRow}>
          <View style={styles.previewHeader}>
            <Text style={styles.name}>{row.full_name || `Row ${row.line_number}`}</Text>
            <Text style={[styles.status, row.status === 'ready' ? styles.ready : styles.invalid]}>{row.status === 'ready' ? 'Ready' : 'Review'}</Text>
          </View>
          <Text style={styles.email}>{row.email} · {row.student_number}</Text>
          <Text style={styles.email}>{row.faculty_name || 'Faculty not set'} · {row.course}</Text>
          {row.message ? <Text style={styles.rowError}>{row.message}</Text> : null}
        </View>)}
        {preview.ready_count > 0 ? <Pressable accessibilityRole="button" disabled={loading} onPress={() => upload('import')} style={[styles.submit, loading && styles.disabled]}>
          <Text style={styles.submitText}>{loading ? 'Importing students...' : `Import ${preview.ready_count} ready students`}</Text>
        </Pressable> : <Text style={styles.rowError}>No rows are ready to import. Correct the file and preview it again.</Text>}
      </View> : null}

      {result ? <View style={styles.resultSection}>
        <Text style={styles.resultTitle}>{result.imported_count || 0} students imported</Text>
        <Text style={styles.resultSummary}>{result.emails_sent || 0} password emails sent; {result.emails_failed || 0} failed. {result.skipped_count || 0} row(s) skipped. Temporary passwords are visible only in this result.</Text>
        {(result.results || []).map((student) => <View key={student.email} style={styles.resultRow}>
          <View style={styles.resultCopy}>
            <Text style={styles.name}>{student.full_name}</Text>
            <Text style={styles.email}>{student.email} · {student.email_sent ? 'Email sent' : 'Email failed'}</Text>
          </View>
          <Text selectable style={styles.password}>{student.temporary_password}</Text>
        </View>)}
        <Text style={styles.warning}>Store or share these temporary passwords securely. Students should change them after signing in.</Text>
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
  label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 7, marginTop: 10 },
  fileButton: { alignItems: 'center', borderColor: colors.line, borderRadius: 7, borderWidth: 1, justifyContent: 'center', minHeight: 46, paddingHorizontal: 11 },
  fileButtonText: { color: colors.ink, fontSize: 12, fontWeight: '600' },
  note: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 8 },
  faculties: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 },
  faculty: { borderColor: colors.line, borderRadius: 16, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 7 },
  facultySelected: { backgroundColor: colors.accent, borderColor: colors.accent },
  facultyText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  facultyTextSelected: { color: colors.white },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 10 },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 15, paddingVertical: 12 },
  submitText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  disabled: { opacity: 0.6 },
  resultSection: { marginTop: 22 },
  resultTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  resultSummary: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 5 },
  previewRow: { backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, paddingHorizontal: 12, paddingVertical: 10 },
  previewHeader: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' },
  name: { color: colors.ink, flex: 1, fontSize: 12, fontWeight: '700' },
  email: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 },
  status: { fontSize: 10, fontWeight: '800' },
  ready: { color: colors.success },
  invalid: { color: colors.danger },
  rowError: { color: colors.danger, fontSize: 10, lineHeight: 15, marginTop: 4 },
  resultRow: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', gap: 10, minHeight: 58, paddingHorizontal: 12 },
  resultCopy: { flex: 1 },
  password: { color: colors.ink, fontFamily: 'monospace', fontSize: 10, marginLeft: 8 },
  warning: { color: colors.danger, fontSize: 11, lineHeight: 17, marginTop: 10 },
});
