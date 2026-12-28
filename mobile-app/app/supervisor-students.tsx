import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getSupervisorStudents, type SupervisorAssignment } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318' };
const filters = [{ key: 'all', title: 'All' }, { key: 'pending', title: 'With pending' }, { key: 'done', title: 'With confirmed' }] as const;

export default function SupervisorStudentsScreen() {
  const [assignments, setAssignments] = useState<SupervisorAssignment[]>([]);
  const [filter, setFilter] = useState<'all' | 'pending' | 'done'>('all');
  const [searchText, setSearchText] = useState('');
  const [search, setSearch] = useState('');
  const [counts, setCounts] = useState({ assignments: 0, pending_periods: 0, done_periods: 0 });
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = useCallback(() => {
    setLoading(true);
    setError('');
    getSupervisorStudents(filter, search)
      .then((response) => { setAssignments(response.assignments); setCounts(response.counts); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load assigned students.'))
      .finally(() => setLoading(false));
  }, [filter, search]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  return <SafeAreaView style={styles.safe}><ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
    <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Dashboard</Text></Pressable>
    <Text style={styles.kicker}>SUPERVISION</Text><Text style={styles.title}>My students</Text>
    <Text style={styles.subtitle}>{counts.pending_periods ? `${counts.pending_periods} pending supervision${counts.pending_periods === 1 ? '' : 's'} · ` : ''}${counts.assignments} assigned student{counts.assignments === 1 ? '' : 's'}</Text>
    <View style={styles.searchRow}>
      <TextInput accessibilityLabel="Search assigned students" onChangeText={setSearchText} onSubmitEditing={() => setSearch(searchText.trim())} placeholder="Search student, company, or internship" placeholderTextColor="#94A3B8" returnKeyType="search" style={styles.search} value={searchText} />
      <Pressable accessibilityRole="button" onPress={() => setSearch(searchText.trim())} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable>
    </View>
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>
      {filters.map((item) => <Pressable accessibilityRole="button" key={item.key} onPress={() => setFilter(item.key)} style={[styles.filter, filter === item.key && styles.filterActive]}><Text style={[styles.filterText, filter === item.key && styles.filterTextActive]}>{item.title}{item.key === 'pending' ? ` · ${counts.pending_periods}` : item.key === 'done' ? ` · ${counts.done_periods}` : ` · ${counts.assignments}`}</Text></Pressable>)}
    </ScrollView>
    {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
    {loading ? <Text style={styles.empty}>Loading assigned students...</Text> : null}
    {!loading && !error && assignments.length === 0 ? <Text style={styles.empty}>No students match this filter.</Text> : null}
    {assignments.map((assignment) => <Pressable accessibilityRole="button" key={assignment.assignment_id} onPress={() => router.push({ pathname: '/supervisor-student', params: { internshipId: String(assignment.internship_id) } })} style={styles.card}>
      <View style={styles.studentHeading}><View style={styles.avatar}><Text style={styles.avatarText}>{assignment.student_name.charAt(0).toUpperCase()}</Text></View><View style={styles.studentCopy}><Text style={styles.name}>{assignment.student_name}</Text><Text style={styles.meta}>{assignment.student_number}{assignment.course ? ` · ${assignment.course}` : ''}</Text></View><Text style={styles.chevron}>›</Text></View>
      <Text style={styles.internship}>{assignment.internship_title}</Text>
      <Text style={styles.meta}>{assignment.company_name} · {assignment.internship_start} to {assignment.internship_end}</Text>
      {assignment.faculty_name ? <Text style={styles.meta}>{assignment.faculty_name}</Text> : null}
      <View style={styles.countRow}><Text style={styles.pendingCount}>{assignment.pending_periods || 0} pending</Text><Text style={styles.doneCount}>{assignment.done_periods || 0} confirmed</Text></View>
      {assignment.periods.map((period) => <View key={period.period_id} style={styles.period}><Text style={styles.periodName}>{period.period_label}</Text><Text style={[styles.periodStatus, period.status === 'done' ? styles.done : period.is_expired ? styles.expired : styles.pending]}>{period.status === 'done' ? 'Done' : period.status === 'inactive' ? 'Inactive — admin extension required' : period.is_expired ? 'Expired — admin extension required' : !period.has_started ? `Scheduled · starts ${period.start_date}` : 'Pending'}</Text></View>)}
      <Text style={styles.details}>View student and internship details ›</Text>
    </Pressable>)}
  </ScrollView></SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 36 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 18 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 5 },
  subtitle: { color: colors.muted, fontSize: 11, marginTop: 5 },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 16 },
  search: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 11, minHeight: 42, paddingHorizontal: 11 },
  searchButton: { alignItems: 'center', backgroundColor: colors.ink, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 13 },
  searchButtonText: { color: colors.white, fontSize: 10, fontWeight: '700' },
  filters: { flexDirection: 'row', gap: 7, paddingVertical: 12 },
  filter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 },
  filterActive: { backgroundColor: colors.accent, borderColor: colors.accent },
  filterText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  filterTextActive: { color: colors.white },
  error: { color: colors.danger, fontSize: 12, marginTop: 10 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 15 },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 9, borderWidth: 1, marginTop: 10, padding: 13 },
  studentHeading: { alignItems: 'center', flexDirection: 'row' },
  avatar: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 20, height: 38, justifyContent: 'center', width: 38 },
  avatarText: { color: colors.accent, fontSize: 15, fontWeight: '800' },
  studentCopy: { flex: 1, marginLeft: 10 },
  name: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 10, marginTop: 4 },
  chevron: { color: colors.muted, fontSize: 22 },
  internship: { color: colors.ink, fontSize: 12, fontWeight: '700', marginTop: 12 },
  countRow: { flexDirection: 'row', gap: 12, marginTop: 10 },
  pendingCount: { color: colors.accent, fontSize: 10, fontWeight: '700' },
  doneCount: { color: '#4B816A', fontSize: 10, fontWeight: '700' },
  period: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', justifyContent: 'space-between', marginTop: 8, paddingTop: 8 },
  periodName: { color: colors.ink, fontSize: 10 },
  periodStatus: { fontSize: 9, fontWeight: '700' },
  done: { color: '#4B816A' },
  pending: { color: colors.accent },
  expired: { color: colors.danger },
  details: { color: colors.accent, fontSize: 10, fontWeight: '700', marginTop: 12, textAlign: 'right' },
});
