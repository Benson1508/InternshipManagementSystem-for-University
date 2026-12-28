import { useEffect, useState } from 'react';
import { Linking, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentOpportunities, toggleSavedStudentOpportunity } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', light: '#F3E7D5', line: '#E3E9F0', warning: '#E4B75B' };
type Opportunity = Record<string, string | number | boolean | null>;

export default function StudentOpportunitiesScreen() {
  const [search, setSearch] = useState('');
  const [opportunities, setOpportunities] = useState<Opportunity[]>([]);
  const [hasActiveInternship, setHasActiveInternship] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = (term = search) => {
    setLoading(true);
    getStudentOpportunities(term).then((response) => {
      setOpportunities(response.opportunities);
      setHasActiveInternship(response.has_active_internship);
      setError('');
    }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load opportunities.')).finally(() => setLoading(false));
  };
  useEffect(() => { load(''); }, []);

  const toggleSaved = async (opportunityId: number) => {
    try {
      const result = await toggleSavedStudentOpportunity(opportunityId);
      setOpportunities((current) => current.map((item) =>
        Number(item.opportunity_id) === opportunityId
          ? { ...item, is_saved: result.saved }
          : item
      ));
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to save opportunity.');
    }
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><View style={styles.heading}><Text style={styles.kicker}>STUDENT</Text><Text style={styles.title}>Opportunities</Text></View></View>
    <ScrollView contentContainerStyle={styles.content}>
      <View style={styles.searchRow}><TextInput value={search} onChangeText={setSearch} onSubmitEditing={() => load(search)} placeholder="Search title or company" placeholderTextColor="#94A3B8" style={styles.search} returnKeyType="search"/><Pressable onPress={() => load(search)} style={styles.searchButton}><Text style={styles.searchText}>Search</Text></Pressable></View>
      {hasActiveInternship ? <Text style={styles.notice}>You have an active or pending internship. You can browse, but cannot apply until it is completed.</Text> : null}
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading opportunities...</Text> : null}
      {!loading && !error && opportunities.length === 0 ? <Text style={styles.empty}>No open opportunities found.</Text> : null}
      {opportunities.map((item) => <View key={String(item.opportunity_id)} style={styles.card}>
        <View style={styles.cardTop}><View style={styles.companyMark}><Text style={styles.companyInitial}>{String(item.company_name || '?').slice(0, 1)}</Text></View><View style={styles.cardHeading}><Text style={styles.position}>{String(item.title)}</Text><Text style={styles.company}>{String(item.company_name)}{item.industry ? ` · ${item.industry}` : ''}</Text></View></View>
        {item.description ? <Text style={styles.description} numberOfLines={4}>{String(item.description)}</Text> : null}
        <Text style={styles.meta}>{String(item.academic_year || '')}{item.location ? ` · ${String(item.location)}` : ''} · {String(item.available_slots)} slots left</Text>
        {item.application_deadline ? <Text style={styles.meta}>Deadline: {String(item.application_deadline)}{item.days_until_deadline !== null ? ` · ${String(item.days_until_deadline)} day(s) remaining` : ''}</Text> : null}
        <Pressable onPress={() => toggleSaved(Number(item.opportunity_id))} style={styles.saveButton}><Text style={styles.saveText}>{item.is_saved ? 'Saved' : 'Save opportunity'}</Text></Pressable>
        {item.application_status ? <Text style={styles.applied}>Application: {String(item.application_status).replace('_', ' ')}</Text> : <Pressable disabled={!item.can_apply} onPress={() => router.push({ pathname: '/student-apply', params: { opportunityId: String(item.opportunity_id), title: String(item.title), company: String(item.company_name) } })} style={[styles.applyButton, !item.can_apply && styles.disabled]}><Text style={styles.applyText}>{item.available_slots === 0 ? 'No slots available' : hasActiveInternship ? 'Current placement active' : 'Apply through IMS'}</Text></Pressable>}
        {!hasActiveInternship && item.application_url ? <Pressable onPress={() => Linking.openURL(String(item.application_url)).catch(() => setError('Unable to open the company application link.'))} style={styles.companyApplyButton}><Text style={styles.companyApplyText}>Apply on Company Site</Text></Pressable> : null}
      </View>)}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.paper },
  header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', paddingHorizontal: 18, paddingVertical: 12 },
  back: { color: colors.accent, fontSize: 33, paddingRight: 12 },
  heading: { flex: 1 },
  kicker: { color: colors.accent, fontSize: 9, fontWeight: '800', letterSpacing: 1.3 },
  title: { color: colors.ink, fontSize: 20, fontWeight: '800', marginTop: 3 },
  content: { padding: 16, paddingBottom: 35 },
  searchRow: { flexDirection: 'row', gap: 8, marginBottom: 14 },
  search: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, color: colors.ink, flex: 1, paddingHorizontal: 12, paddingVertical: 11 },
  searchButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 8, justifyContent: 'center', paddingHorizontal: 15 },
  searchText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  notice: { backgroundColor: '#FFF4DA', borderRadius: 7, color: '#795E1D', fontSize: 12, lineHeight: 18, marginBottom: 12, padding: 12 },
  error: { color: '#B45F4B', fontSize: 12, marginVertical: 10 },
  empty: { color: colors.muted, fontSize: 13, paddingVertical: 18 },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 11, padding: 15 },
  cardTop: { alignItems: 'center', flexDirection: 'row' },
  companyMark: { alignItems: 'center', backgroundColor: colors.light, borderRadius: 7, height: 40, justifyContent: 'center', width: 40 },
  companyInitial: { color: colors.accent, fontSize: 17, fontWeight: '800' },
  cardHeading: { flex: 1, marginLeft: 12 },
  position: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  company: { color: colors.muted, fontSize: 12, marginTop: 4 },
  description: { color: colors.ink, fontSize: 12, lineHeight: 18, marginTop: 12 },
  meta: { color: colors.muted, fontSize: 11, marginTop: 11 },
  applied: { color: colors.accent, fontSize: 12, fontWeight: '700', marginTop: 13, textTransform: 'capitalize' },
  applyButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 13, paddingVertical: 11 },
  companyApplyButton: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.accent, borderRadius: 7, borderWidth: 1, marginTop: 9, paddingVertical: 11 },
  companyApplyText: { color: colors.accent, fontSize: 12, fontWeight: '800' },
  disabled: { backgroundColor: '#AAB1BA' },
  applyText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  saveButton: { alignItems: 'center', borderColor: colors.accent, borderRadius: 7, borderWidth: 1, marginTop: 10, paddingVertical: 9 },
  saveText: { color: colors.accent, fontSize: 11, fontWeight: '800' },
});
