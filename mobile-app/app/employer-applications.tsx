import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerApplications } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
const statuses = [
  { key: '', label: 'All' },
  { key: 'submitted', label: 'Submitted' },
  { key: 'under_review', label: 'In review' },
  { key: 'approved', label: 'Approved' },
  { key: 'rejected', label: 'Rejected' },
];
type Row = Record<string, string | number | null>;

export default function EmployerApplicationsScreen() {
  const params = useLocalSearchParams<{ opportunityId?: string | string[] }>();
  const routeOpportunityId = Number(Array.isArray(params.opportunityId) ? params.opportunityId[0] : params.opportunityId) || 0;
  const [status, setStatus] = useState('');
  const [opportunityId, setOpportunityId] = useState(routeOpportunityId);
  const [searchText, setSearchText] = useState('');
  const [search, setSearchQuery] = useState('');
  const [page, setPage] = useState(1);
  const [applications, setApplications] = useState<Row[]>([]);
  const [opportunities, setOpportunities] = useState<Array<{ opportunity_id: number; title: string }>>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [pagination, setPagination] = useState({ page: 1, per_page: 20, total: 0, total_pages: 1 });
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => { setOpportunityId(routeOpportunityId); setPage(1); }, [routeOpportunityId]);

  const load = useCallback(() => {
    setLoading(true);
    setError('');
    getEmployerApplications({ status, search, opportunityId, page })
      .then((response) => {
        setApplications(response.applications);
        setOpportunities(response.opportunities);
        setCounts(response.status_counts);
        setPagination(response.pagination);
      })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load applications.'))
      .finally(() => setLoading(false));
  }, [status, search, opportunityId, page]);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const setFilterStatus = (nextStatus: string) => { setStatus(nextStatus); setPage(1); };
  const setFilterOpportunity = (nextId: number) => { setOpportunityId(nextId); setPage(1); };
  const applySearch = (nextSearch: string) => { setSearchText(nextSearch); setSearchQuery(nextSearch.trim()); setPage(1); };
  const allCount = Object.values(counts).reduce((total, count) => total + count, 0);

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <EmployerBackButton />
      <Text style={styles.kicker}>HIRING</Text>
      <Text style={styles.title}>Applications</Text>
      <Text style={styles.subtitle}>{pagination.total} matching applications</Text>

      <View style={styles.searchRow}>
        <TextInput accessibilityLabel="Search applications" onChangeText={setSearchText} onSubmitEditing={() => applySearch(searchText)} placeholder="Search student or opportunity" placeholderTextColor="#94A3B8" returnKeyType="search" style={styles.searchInput} value={searchText} />
        <Pressable accessibilityRole="button" onPress={() => applySearch(searchText)} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable>
      </View>

      <ScrollView contentContainerStyle={styles.filterRow} horizontal showsHorizontalScrollIndicator={false}>
        {statuses.map((item) => {
          const count = item.key ? counts[item.key] || 0 : allCount;
          return <Pressable accessibilityRole="button" key={item.key || 'all'} onPress={() => setFilterStatus(item.key)} style={[styles.filter, status === item.key && styles.filterSelected]}>
            <Text style={[styles.filterText, status === item.key && styles.filterTextSelected]}>{item.label} · {count}</Text>
          </Pressable>;
        })}
      </ScrollView>

      {opportunities.length ? <ScrollView contentContainerStyle={styles.opportunityRow} horizontal showsHorizontalScrollIndicator={false}>
        <Pressable accessibilityRole="button" onPress={() => setFilterOpportunity(0)} style={[styles.opportunityFilter, opportunityId === 0 && styles.opportunityFilterSelected]}><Text style={[styles.opportunityFilterText, opportunityId === 0 && styles.opportunityFilterTextSelected]}>All opportunities</Text></Pressable>
        {opportunities.map((item) => <Pressable accessibilityRole="button" key={item.opportunity_id} onPress={() => setFilterOpportunity(item.opportunity_id)} style={[styles.opportunityFilter, opportunityId === item.opportunity_id && styles.opportunityFilterSelected]}><Text numberOfLines={1} style={[styles.opportunityFilterText, opportunityId === item.opportunity_id && styles.opportunityFilterTextSelected]}>{item.title}</Text></Pressable>)}
      </ScrollView> : null}

      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading applications...</Text> : null}
      {!loading && !error && applications.length === 0 ? <Text style={styles.empty}>No applications match these filters.</Text> : null}

      {applications.map((application) => <Pressable accessibilityRole="button" key={String(application.application_id)} onPress={() => router.push({ pathname: '/employer-application', params: { id: String(application.application_id) } })} style={({ pressed }) => [styles.application, pressed && styles.pressed]}>
        <View style={styles.applicationTop}>
          <View style={styles.studentMark}><Text style={styles.studentInitial}>{String(application.student_name || '?').slice(0, 1).toUpperCase()}</Text></View>
          <View style={styles.applicationCopy}>
            <Text style={styles.studentName}>{String(application.student_name || 'Student')}</Text>
            <Text style={styles.meta}>{String(application.student_number || '')} · {String(application.course || '')}</Text>
          </View>
          <Text style={[styles.badge, application.status === 'approved' ? styles.approved : application.status === 'rejected' ? styles.rejected : styles.pending]}>{String(application.status || '').replace('_', ' ')}</Text>
        </View>
        <Text style={styles.opportunityTitle}>{String(application.opportunity_title || '')}</Text>
        <View style={styles.applicationBottom}><Text style={styles.meta}>{Number(application.document_count || 0)} attached files · {String(application.academic_year || '')}</Text><Text style={styles.openDetail}>Review ›</Text></View>
      </Pressable>)}

      {!loading && pagination.total_pages > 1 ? <View style={styles.pagination}>
        <Pressable accessibilityRole="button" disabled={page <= 1} onPress={() => setPage((current) => Math.max(1, current - 1))} style={[styles.pageButton, page <= 1 && styles.disabled]}><Text style={styles.pageText}>Previous</Text></Pressable>
        <Text style={styles.pageInfo}>{pagination.page} / {pagination.total_pages}</Text>
        <Pressable accessibilityRole="button" disabled={page >= pagination.total_pages} onPress={() => setPage((current) => Math.min(pagination.total_pages, current + 1))} style={[styles.pageButton, page >= pagination.total_pages && styles.disabled]}><Text style={styles.pageText}>Next</Text></Pressable>
      </View> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 36 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 },
  title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 },
  subtitle: { color: colors.muted, fontSize: 12, marginTop: 5 },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 18 },
  searchInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 12, minHeight: 44, paddingHorizontal: 12 },
  searchButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 15 },
  searchButtonText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  filterRow: { flexDirection: 'row', gap: 7, paddingVertical: 12 },
  filter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, paddingHorizontal: 11, paddingVertical: 9 },
  filterSelected: { backgroundColor: colors.ink, borderColor: colors.ink },
  filterText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  filterTextSelected: { color: colors.white },
  opportunityRow: { flexDirection: 'row', gap: 7, paddingBottom: 12 },
  opportunityFilter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, maxWidth: 210, paddingHorizontal: 10, paddingVertical: 8 },
  opportunityFilterSelected: { backgroundColor: colors.accentLight, borderColor: colors.accent },
  opportunityFilterText: { color: colors.muted, fontSize: 10, fontWeight: '600' },
  opportunityFilterTextSelected: { color: colors.accent },
  application: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 9, padding: 13 },
  pressed: { opacity: 0.82 },
  applicationTop: { alignItems: 'center', flexDirection: 'row' },
  studentMark: { alignItems: 'center', backgroundColor: colors.accentLight, borderRadius: 18, height: 36, justifyContent: 'center', width: 36 },
  studentInitial: { color: colors.accent, fontSize: 14, fontWeight: '800' },
  applicationCopy: { flex: 1, marginLeft: 10 },
  studentName: { color: colors.ink, fontSize: 13, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 10, marginTop: 3 },
  badge: { borderRadius: 5, fontSize: 9, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 7, paddingVertical: 5, textTransform: 'capitalize' },
  approved: { backgroundColor: '#E4F1E9', color: '#4B816A' },
  rejected: { backgroundColor: '#F9E8E4', color: '#A85D4E' },
  pending: { backgroundColor: '#FBF1D8', color: '#96701F' },
  opportunityTitle: { color: colors.ink, fontSize: 12, fontWeight: '700', marginLeft: 46, marginTop: 10 },
  applicationBottom: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginLeft: 46, marginTop: 8 },
  openDetail: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  error: { color: colors.danger, fontSize: 12, marginTop: 14 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 18 },
  pagination: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 8 },
  pageButton: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 12, paddingVertical: 9 },
  disabled: { opacity: 0.45 },
  pageText: { color: colors.ink, fontSize: 11, fontWeight: '700' },
  pageInfo: { color: colors.muted, fontSize: 11 },
});