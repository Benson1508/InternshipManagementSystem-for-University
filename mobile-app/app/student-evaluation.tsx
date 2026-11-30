import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentEvaluation } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', success: '#4B816A', warning: '#9A741D', danger: '#B45F4B' };
type Evaluation = Record<string, string | number | null>;
export default function StudentEvaluationScreen() {
  const [evaluation, setEvaluation] = useState<Evaluation | null>(null);
  const [error, setError] = useState('');
  useEffect(() => { getStudentEvaluation().then((result) => setEvaluation(result.evaluation)).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load evaluation.')); }, []);
  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><View><Text style={styles.kicker}>STUDENT RECORDS</Text><Text style={styles.title}>My evaluation</Text></View></View>
    <ScrollView contentContainerStyle={styles.content}>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {!evaluation && !error ? <Text style={styles.empty}>No evaluation has been submitted for your internships yet.</Text> : null}
      {evaluation ? <View style={styles.card}>
        <Text style={styles.status}>{String(evaluation.status).toUpperCase()}</Text>
        <Text style={styles.internship}>{String(evaluation.internship_title || 'Internship evaluation')}</Text>
        <Text style={styles.company}>{String(evaluation.company_name || '')}</Text>
        <Text style={styles.pending}>
          {evaluation.status === 'approved'
            ? 'The evaluation has been reviewed. Results are confidential and are not available in the student app.'
            : 'The evaluation has been submitted to the faculty administrator for review. Results are not available in the student app.'}
        </Text>
      </View> : null}
    </ScrollView>
  </SafeAreaView>;
}
const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 }, back: { color: colors.accent, fontSize: 32, marginRight: 13 }, kicker: { color: colors.accent, fontSize: 9, fontWeight: '800', letterSpacing: 1.3 }, title: { color: colors.ink, fontSize: 20, fontWeight: '800', marginTop: 3 }, content: { padding: 16 }, error: { color: colors.danger, fontSize: 12 }, empty: { color: colors.muted, fontSize: 13, lineHeight: 20, paddingVertical: 20 }, card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, padding: 16 }, status: { color: colors.success, fontSize: 10, fontWeight: '800', letterSpacing: 1 }, internship: { color: colors.ink, fontSize: 17, fontWeight: '800', marginTop: 9 }, company: { color: colors.muted, fontSize: 12, marginTop: 4 }, pending: { backgroundColor: '#FFF4DA', borderRadius: 7, color: colors.warning, fontSize: 12, lineHeight: 19, marginTop: 16, padding: 12 } });
