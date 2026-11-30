import { useEffect, useState } from 'react';
import { router } from 'expo-router';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getPublicOpportunities } from '../lib/api';

const colors = { ink: '#1C2B3A', muted: '#5E6B72', paper: '#F4F5F1', white: '#FFFFFF', accent: '#B98A2E', accentDark: '#96701F', forest: '#2B4B3C', line: '#E1E0D6', danger: '#A24C38' };
type Opportunity = { opportunity_id: number; title: string; description: string; academic_year: string; slots_available: number; start_date: string; end_date: string; location: string; company_name: string; industry: string | null };

export default function PublicOpportunitiesScreen() {
  const [opportunities, setOpportunities] = useState<Opportunity[]>([]);
  const [search, setSearch] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = async (term = search) => {
    setLoading(true);
    setError('');
    try {
      const response = await getPublicOpportunities(term.trim());
      setOpportunities(response.opportunities);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to load opportunities.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { load(''); }, []);

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.replace('/')} style={styles.back}><Text style={styles.backText}>‹ Home</Text></Pressable>
        <Text style={styles.eyebrow}>STUDENT OPPORTUNITIES</Text>
        <Text style={styles.title}>All opportunities</Text>
        <Text style={styles.subtitle}>Browse every open opportunity currently available to students.</Text>

        <View style={styles.searchRow}>
          <TextInput value={search} onChangeText={setSearch} onSubmitEditing={() => load(search)} placeholder="Search role, organization, or location" placeholderTextColor="#87918C" returnKeyType="search" style={styles.searchInput}/>
          <Pressable onPress={() => load(search)} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable>
        </View>

        {loading ? <Text style={styles.stateText}>Loading opportunities...</Text> : null}
        {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
        {!loading && !error && opportunities.length === 0 ? <Text style={styles.stateText}>No open opportunities found.</Text> : null}

        {opportunities.map((opportunity) => <View key={opportunity.opportunity_id} style={styles.card}>
          <View style={styles.cardHeading}><Text style={styles.cardTitle}>{opportunity.title}</Text><Text style={styles.openBadge}>Open</Text></View>
          <Text style={styles.company}>{opportunity.company_name}{opportunity.industry ? ` · ${opportunity.industry}` : ''}</Text>
          {opportunity.description ? <Text style={styles.description}>{opportunity.description}</Text> : null}
          <View style={styles.details}>
            <Text style={styles.detail}>{opportunity.slots_available} slots</Text>
            <Text style={styles.detail}>{opportunity.academic_year}</Text>
            {opportunity.location ? <Text style={styles.detail}>{opportunity.location}</Text> : null}
          </View>
          <Text style={styles.dates}>{opportunity.start_date} to {opportunity.end_date}</Text>
          <Pressable onPress={() => router.push('/login')} style={styles.applyButton}><Text style={styles.applyText}>Login to Apply</Text></Pressable>
        </View>)}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { padding: 20, paddingBottom: 36 },
  back: { alignSelf: 'flex-start', marginBottom: 20, paddingVertical: 5 },
  backText: { color: colors.accentDark, fontSize: 13, fontWeight: '700' },
  eyebrow: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.4 },
  title: { color: colors.ink, fontFamily: 'Georgia', fontSize: 28, fontWeight: '700', marginTop: 7 },
  subtitle: { color: colors.muted, fontSize: 13, lineHeight: 19, marginTop: 7 },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 18 },
  searchInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 12, minWidth: 0, paddingHorizontal: 11, paddingVertical: 11 },
  searchButton: { alignItems: 'center', backgroundColor: colors.forest, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 14 },
  searchButtonText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 12, padding: 14 },
  cardHeading: { alignItems: 'flex-start', flexDirection: 'row', gap: 8, justifyContent: 'space-between' },
  cardTitle: { color: colors.ink, flex: 1, fontSize: 15, fontWeight: '800' },
  openBadge: { backgroundColor: '#EDF7F3', borderRadius: 10, color: colors.forest, fontSize: 10, fontWeight: '700', overflow: 'hidden', paddingHorizontal: 8, paddingVertical: 3 },
  company: { color: colors.muted, fontSize: 12, marginTop: 6 },
  description: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 10 },
  details: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 },
  detail: { backgroundColor: colors.paper, borderRadius: 5, color: colors.ink, fontSize: 10, overflow: 'hidden', paddingHorizontal: 8, paddingVertical: 5 },
  dates: { color: colors.muted, fontSize: 11, marginTop: 10 },
  applyButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 6, marginTop: 13, paddingVertical: 11 },
  applyText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  stateText: { color: colors.muted, fontSize: 13, marginTop: 18 },
  error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 16 },
});
