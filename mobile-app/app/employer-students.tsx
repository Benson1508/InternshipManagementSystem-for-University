import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerStudents } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
type Student = Record<string, string | number | null>;
const filters = [{ key: '', label: 'All' }, { key: 'pending', label: 'Pending' }, { key: 'in_progress', label: 'In progress' }, { key: 'completed', label: 'Completed' }];

export default function EmployerStudentsScreen() {
  const [students, setStudents] = useState<Student[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [status, setStatus] = useState('');
  const [searchText, setSearchText] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({ page: 1, total_pages: 1, total: 0 });
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = useCallback(() => {
    setLoading(true); setError('');
    getEmployerStudents({ status, search, page })
      .then((response) => { setStudents(response.students); setCounts(response.status_counts); setPagination(response.pagination); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load assigned students.'))
      .finally(() => setLoading(false));
  }, [status, search, page]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const applySearch = () => { setSearch(searchText.trim()); setPage(1); };
  const total = Object.values(counts).reduce((sum, count) => sum + count, 0);

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <EmployerBackButton />
      <Text style={styles.kicker}>PLACEMENTS</Text><Text style={styles.title}>My students</Text><Text style={styles.subtitle}>{pagination.total} matching assignments</Text>

      <View style={styles.searchRow}><TextInput accessibilityLabel="Search assigned students" onChangeText={setSearchText} onSubmitEditing={applySearch} placeholder="Search name, number, or internship" placeholderTextColor="#94A3B8" returnKeyType="search" style={styles.searchInput} value={searchText} /><Pressable accessibilityRole="button" onPress={applySearch} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable></View>
      <ScrollView contentContainerStyle={styles.filters} horizontal showsHorizontalScrollIndicator={false}>{filters.map((item) => <Pressable accessibilityRole="button" key={item.key || 'all'} onPress={() => { setStatus(item.key); setPage(1); }} style={[styles.filter, status === item.key && styles.filterActive]}><Text style={[styles.filterText, status === item.key && styles.filterTextActive]}>{item.label} · {item.key ? counts[item.key] || 0 : total}</Text></Pressable>)}</ScrollView>

      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading assigned students...</Text> : null}
      {!loading && !students.length ? <Text style={styles.empty}>No assigned students match this filter.</Text> : null}
      {students.map((student) => {
        const internshipStatus = String(student.status || 'pending');
        const evaluationCount = Number(student.evaluation_count || 0);
        return <View key={String(student.internship_id)} style={styles.student}>
          <View style={styles.studentTop}><View style={styles.initial}><Text style={styles.initialText}>{String(student.student_name || '?').slice(0, 1).toUpperCase()}</Text></View><View style={styles.studentCopy}><Text style={styles.name}>{String(student.student_name || 'Student')}</Text><Text style={styles.meta}>{String(student.student_number || '')} · {String(student.course || '')}</Text></View><Text style={[styles.badge, internshipStatus === 'in_progress' ? styles.progress : internshipStatus === 'completed' ? styles.complete : styles.pending]}>{internshipStatus.replace('_', ' ')}</Text></View>
          <Text style={styles.internshipTitle}>{String(student.title || '')}</Text>
          <Text style={styles.meta}>{String(student.start_date || '')} to {String(student.end_date || '')} · {String(student.location || '')}</Text>
          {student.faculty_name ? <Text style={styles.meta}>{String(student.faculty_name)}</Text> : null}
          <View style={styles.metrics}><Text style={styles.metric}>Reports · {Number(student.report_count || 0)}</Text><Text style={styles.metric}>Evaluation · {student.latest_evaluation_status ? String(student.latest_evaluation_status) : 'Not submitted'}</Text></View>
          <View style={styles.actions}>
            {student.student_email ? <Pressable accessibilityLabel={`Email ${String(student.student_name)}`} accessibilityRole="link" onPress={() => Linking.openURL(`mailto:${String(student.student_email)}`)} style={styles.action}><Text style={styles.actionText}>Email</Text></Pressable> : null}
            {student.student_phone ? <Pressable accessibilityLabel={`Call ${String(student.student_name)}`} accessibilityRole="link" onPress={() => Linking.openURL(`tel:${String(student.student_phone)}`)} style={styles.action}><Text style={styles.actionText}>Call</Text></Pressable> : null}
            {student.resume_url ? <Pressable accessibilityRole="link" onPress={() => Linking.openURL(String(student.resume_url))} style={styles.action}><Text style={styles.actionText}>Resume</Text></Pressable> : null}
            {internshipStatus !== 'completed' && evaluationCount === 0 ? <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/employer-evaluate', params: { internshipId: String(student.internship_id), studentId: String(student.student_id) } })} style={styles.evaluateAction}><Text style={styles.evaluateText}>Evaluate</Text></Pressable> : null}
          </View>
        </View>;
      })}

      {!loading && pagination.total_pages > 1 ? <View style={styles.pagination}><Pressable accessibilityRole="button" disabled={page <= 1} onPress={() => setPage((current) => Math.max(1, current - 1))} style={[styles.pageButton, page <= 1 && styles.disabled]}><Text style={styles.pageText}>Previous</Text></Pressable><Text style={styles.meta}>Page {page} of {pagination.total_pages}</Text><Pressable accessibilityRole="button" disabled={page >= pagination.total_pages} onPress={() => setPage((current) => Math.min(pagination.total_pages, current + 1))} style={[styles.pageButton, page >= pagination.total_pages && styles.disabled]}><Text style={styles.pageText}>Next</Text></Pressable></View> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 35 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, subtitle: { color: colors.muted, fontSize: 11, marginTop: 5 },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 17 }, searchInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 11, minHeight: 43, paddingHorizontal: 11 }, searchButton: { alignItems: 'center', backgroundColor: colors.ink, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 13 }, searchButtonText: { color: colors.white, fontSize: 10, fontWeight: '700' }, filters: { flexDirection: 'row', gap: 7, paddingVertical: 12 }, filter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 }, filterActive: { backgroundColor: colors.ink, borderColor: colors.ink }, filterText: { color: colors.muted, fontSize: 9, fontWeight: '700' }, filterTextActive: { color: colors.white },
  student: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 10, padding: 13 }, studentTop: { alignItems: 'center', flexDirection: 'row' }, initial: { alignItems: 'center', backgroundColor: colors.accentLight, borderRadius: 18, height: 36, justifyContent: 'center', width: 36 }, initialText: { color: colors.accent, fontSize: 14, fontWeight: '800' }, studentCopy: { flex: 1, marginLeft: 9 }, name: { color: colors.ink, fontSize: 13, fontWeight: '800' }, meta: { color: colors.muted, fontSize: 10, marginTop: 5 }, badge: { borderRadius: 5, fontSize: 9, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 7, paddingVertical: 5, textTransform: 'capitalize' }, pending: { backgroundColor: '#FBF1D8', color: '#96701F' }, progress: { backgroundColor: colors.accentLight, color: colors.accent }, complete: { backgroundColor: '#E4F1E9', color: '#4B816A' }, internshipTitle: { color: colors.ink, fontSize: 12, fontWeight: '700', marginTop: 11 }, metrics: { borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginTop: 11, paddingTop: 9 }, metric: { color: colors.muted, fontSize: 10, fontWeight: '600' }, actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 7, marginTop: 11 }, action: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 11, paddingVertical: 7 }, actionText: { color: colors.ink, fontSize: 10, fontWeight: '700' }, evaluateAction: { backgroundColor: colors.accent, borderRadius: 6, paddingHorizontal: 12, paddingVertical: 7 }, evaluateText: { color: colors.white, fontSize: 10, fontWeight: '800' },
  empty: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 17 }, error: { color: colors.danger, fontSize: 11, marginTop: 12 }, pagination: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 8 }, pageButton: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 11, paddingVertical: 8 }, pageText: { color: colors.ink, fontSize: 10, fontWeight: '700' }, disabled: { opacity: 0.45 },
});