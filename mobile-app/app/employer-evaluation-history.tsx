import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerEvaluationHistory } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
type Evaluation = Record<string, string | number | null>;
const statuses = [{ key: '', label: 'All' }, { key: 'pending', label: 'Pending' }, { key: 'approved', label: 'Approved' }, { key: 'rejected', label: 'Rejected' }];
const objectives = [
  ['business_knowledge', 'Business Knowledge'], ['professional_conduct', 'Professional Conduct'], ['motivation', 'Motivation'],
  ['communication', 'Communication'], ['initiative', 'Initiative'], ['working_with_others', 'Working with others'],
  ['self_organisation', 'Self-Organisation'], ['adaptability', 'Adaptability'], ['technical_knowledge', 'Technical Knowledge'],
  ['time_management', 'Time Management'],
];

function parseAssessment(value: string | number | null): Record<string, number | null> | null {
  if (typeof value !== 'string') return null;
  try {
    const parsed: unknown = JSON.parse(value);
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return null;
    const record = parsed as Record<string, unknown>;
    const result: Record<string, number | null> = {};
    for (const [key] of objectives) {
      const rating = record[key];
      if (rating === null || rating === 'not_tested') result[key] = null;
      else if (typeof rating === 'number' && Number.isInteger(rating) && rating >= 1 && rating <= 4) result[key] = rating;
      else return null;
    }
    return result;
  } catch {
    return null;
  }
}

export default function EmployerEvaluationHistoryScreen() {
  const [evaluations, setEvaluations] = useState<Evaluation[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [status, setStatus] = useState('');
  const [searchText, setSearchText] = useState('');
  const [search, setSearchQuery] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({ page: 1, total_pages: 1, total: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const load = useCallback(() => {
    setLoading(true); setError('');
    getEmployerEvaluationHistory({ status, search, page })
      .then((response) => { setEvaluations(response.evaluations); setCounts(response.status_counts); setPagination(response.pagination); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load evaluation history.'))
      .finally(() => setLoading(false));
  }, [status, search, page]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const applySearch = () => { setSearchQuery(searchText.trim()); setPage(1); };
  const total = Object.values(counts).reduce<number>((sum, count) => sum + Number(count ?? 0), 0);

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <EmployerBackButton />
      <View style={styles.heading}><View><Text style={styles.kicker}>STUDENT PERFORMANCE</Text><Text style={styles.title}>Evaluation history</Text></View><Pressable accessibilityRole="button" onPress={() => router.push('/employer-evaluate')} style={styles.newButton}><Text style={styles.newText}>＋ New</Text></Pressable></View>
      <Text style={styles.subtitle}>{pagination.total} evaluations</Text>
      <View style={styles.searchRow}><TextInput accessibilityLabel="Search evaluations" onChangeText={setSearchText} onSubmitEditing={applySearch} placeholder="Search student or internship" placeholderTextColor="#94A3B8" returnKeyType="search" style={styles.searchInput} value={searchText} /><Pressable accessibilityRole="button" onPress={applySearch} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable></View>
      <ScrollView contentContainerStyle={styles.statusRow} horizontal showsHorizontalScrollIndicator={false}>{statuses.map((item) => <Pressable accessibilityRole="button" key={item.key || 'all'} onPress={() => { setStatus(item.key); setPage(1); }} style={[styles.filter, status === item.key && styles.filterActive]}><Text style={[styles.filterText, status === item.key && styles.filterTextActive]}>{item.label} · {item.key ? counts[item.key] || 0 : total}</Text></Pressable>)}</ScrollView>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading evaluation history...</Text> : null}
      {!loading && !evaluations.length ? <Text style={styles.empty}>No evaluations match these filters.</Text> : null}
      {evaluations.map((evaluation) => <View key={String(evaluation.evaluation_id)} style={styles.evaluation}>
        <View style={styles.cardTop}><View style={styles.cardTitle}><Text style={styles.student}>{String(evaluation.student_name || '')}</Text><Text style={styles.meta}>{String(evaluation.student_number || '')} · {String(evaluation.course || '')}</Text></View><Text style={[styles.badge, evaluation.status === 'approved' ? styles.approved : evaluation.status === 'rejected' ? styles.rejected : styles.pending]}>{String(evaluation.status || '')}</Text></View>
        <Text style={styles.internship}>{String(evaluation.internship_title || '')}</Text>
        {(() => {
          const assessment = parseAssessment(evaluation.assessment_scores);
          const total = assessment ? Object.values(assessment).reduce<number>((sum, value) => sum + (typeof value === 'number' ? value : 0), 0) : 0;
          return <>
            <View style={styles.scoreRow}><Text style={styles.score}>{assessment ? `${total} / 40` : <>{Number(evaluation.overall_score || 0).toFixed(1)}<Text style={styles.scoreMax}> / 5</Text></>}</Text><Text style={styles.meta}>Submitted {String(evaluation.submitted_at || '')}</Text></View>
            <View style={styles.criteria}>{(assessment ? objectives.map(([key, label]) => [label, assessment[key]]) : [
              ['Performance', evaluation.score_performance], ['Communication', evaluation.score_communication], ['Initiative', evaluation.score_initiative], ['Teamwork', evaluation.score_teamwork], ['Professionalism', evaluation.score_professionalism],
            ]).map(([label, value]) => <View key={String(label)} style={styles.criterion}><Text style={styles.criterionValue}>{assessment ? (value === null ? 'NT' : String(value)) : String(value ?? '—')}</Text><Text style={styles.criterionLabel}>{String(label)}</Text></View>)}</View>
            {assessment && evaluation.supervisor_signature ? <Text style={styles.comments}>Sign &amp; Stamp: {String(evaluation.supervisor_signature)}</Text> : null}
            {!assessment && evaluation.comments ? <Text style={styles.comments} numberOfLines={4}>{String(evaluation.comments)}</Text> : null}
          </>;
        })()}
        {evaluation.approved_by_email ? <Text style={styles.meta}>Reviewed by {String(evaluation.approved_by_email)}</Text> : null}
      </View>)}

      {!loading && pagination.total_pages > 1 ? <View style={styles.pagination}><Pressable accessibilityRole="button" disabled={page <= 1} onPress={() => setPage((current) => Math.max(1, current - 1))} style={[styles.pageButton, page <= 1 && styles.disabled]}><Text style={styles.pageText}>Previous</Text></Pressable><Text style={styles.meta}>Page {page} of {pagination.total_pages}</Text><Pressable accessibilityRole="button" disabled={page >= pagination.total_pages} onPress={() => setPage((current) => Math.min(pagination.total_pages, current + 1))} style={[styles.pageButton, page >= pagination.total_pages && styles.disabled]}><Text style={styles.pageText}>Next</Text></Pressable></View> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 36 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, heading: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 6 }, subtitle: { color: colors.muted, fontSize: 11, marginTop: 5 }, newButton: { backgroundColor: colors.accent, borderRadius: 6, paddingHorizontal: 11, paddingVertical: 9 }, newText: { color: colors.white, fontSize: 10, fontWeight: '800' },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 15 }, searchInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 11, minHeight: 42, paddingHorizontal: 11 }, searchButton: { alignItems: 'center', backgroundColor: colors.ink, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 12 }, searchButtonText: { color: colors.white, fontSize: 10, fontWeight: '700' }, statusRow: { flexDirection: 'row', gap: 7, paddingVertical: 12 }, filter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 }, filterActive: { backgroundColor: colors.ink, borderColor: colors.ink }, filterText: { color: colors.muted, fontSize: 9, fontWeight: '700' }, filterTextActive: { color: colors.white },
  evaluation: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 10, padding: 13 }, cardTop: { alignItems: 'center', flexDirection: 'row' }, cardTitle: { flex: 1 }, student: { color: colors.ink, fontSize: 13, fontWeight: '800' }, meta: { color: colors.muted, fontSize: 9, marginTop: 4 }, badge: { borderRadius: 5, fontSize: 9, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 7, paddingVertical: 5, textTransform: 'capitalize' }, approved: { backgroundColor: '#E4F1E9', color: '#4B816A' }, rejected: { backgroundColor: '#F9E8E4', color: '#A85D4E' }, pending: { backgroundColor: '#FBF1D8', color: '#96701F' }, internship: { color: colors.ink, fontSize: 11, fontWeight: '700', marginTop: 10 }, scoreRow: { alignItems: 'center', borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', justifyContent: 'space-between', marginTop: 10, paddingTop: 9 }, score: { color: colors.accent, fontSize: 19, fontWeight: '800' }, scoreMax: { color: colors.muted, fontSize: 10, fontWeight: '500' }, criteria: { flexDirection: 'row', flexWrap: 'wrap', gap: 5, marginTop: 10 }, criterion: { alignItems: 'center', backgroundColor: colors.paper, borderRadius: 5, minWidth: 56, paddingHorizontal: 7, paddingVertical: 6 }, criterionValue: { color: colors.ink, fontSize: 11, fontWeight: '800' }, criterionLabel: { color: colors.muted, fontSize: 8, marginTop: 3 }, comments: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 10 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 18 }, error: { color: colors.danger, fontSize: 11, marginTop: 12 }, pagination: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 8 }, pageButton: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 11, paddingVertical: 8 }, pageText: { color: colors.ink, fontSize: 10, fontWeight: '700' }, disabled: { opacity: 0.45 },
});