import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerDashboard, getEmployerEligibleInternships, submitEmployerEvaluation } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', danger: '#D08770' };
const criteria = [
  { key: 'business_knowledge', label: 'Business Knowledge' },
  { key: 'professional_conduct', label: 'Professional Conduct' },
  { key: 'motivation', label: 'Motivation' },
  { key: 'communication', label: 'Communication' },
  { key: 'initiative', label: 'Initiative' },
  { key: 'working_with_others', label: 'Working with others' },
  { key: 'self_organisation', label: 'Self-Organisation' },
  { key: 'adaptability', label: 'Adaptability' },
  { key: 'technical_knowledge', label: 'Technical Knowledge' },
  { key: 'time_management', label: 'Time Management' },
] as const;
type ObjectiveKey = (typeof criteria)[number]['key'];
type Rating = number | 'not_tested' | null;
type EligibleInternship = Record<string, string | number>;

export default function EmployerEvaluateScreen() {
  const params = useLocalSearchParams<{ internshipId?: string | string[]; studentId?: string | string[] }>();
  const paramNumber = (value?: string | string[]) => Number(Array.isArray(value) ? value[0] : value) || 0;
  const [eligible, setEligible] = useState<EligibleInternship[]>([]);
  const [internshipId, setInternshipId] = useState(paramNumber(params.internshipId));
  const [evaluationDate, setEvaluationDate] = useState(() => {
    const today = new Date();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    return `${today.getFullYear()}-${month}-${day}`;
  });
  const [supervisorName, setSupervisorName] = useState('');
  const [supervisorSignature, setSupervisorSignature] = useState('');
  const [ratings, setRatings] = useState<Partial<Record<ObjectiveKey, Rating>>>({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    Promise.all([getEmployerEligibleInternships(), getEmployerDashboard()])
      .then(([evaluationData, dashboard]) => {
        setEligible(evaluationData.eligible_internships);
        setInternshipId((current) => current || paramNumber(params.internshipId) || Number(evaluationData.eligible_internships[0]?.internship_id || 0));
        setSupervisorName(dashboard.employer.contact_name || '');
      })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load eligible internships.'))
      .finally(() => setLoading(false));
  }, [params.internshipId]);

  const selected = eligible.find((item) => Number(item.internship_id) === internshipId);
  const setRating = (key: ObjectiveKey, value: Rating) => setRatings((current) => ({ ...current, [key]: value }));
  const assessmentTotal = criteria.reduce((total, item) => {
    const rating = ratings[item.key];
    return total + (typeof rating === 'number' ? rating : 0);
  }, 0);

  const submit = async () => {
    if (!internshipId || !selected) { setError('Select an eligible student.'); return; }
    if (!evaluationDate || !supervisorName.trim() || !supervisorSignature.trim()) { setError('Enter the date, supervisor name, and sign/stamp details.'); return; }
    if (criteria.some((item) => ratings[item.key] === undefined || ratings[item.key] === null)) { setError('Rate every objective or mark it as not tested.'); return; }
    setSaving(true); setError('');
    try {
      await submitEmployerEvaluation({
        internship_id: internshipId,
        student_id: Number(selected.student_id),
        evaluation_date: evaluationDate,
        supervisor_name: supervisorName.trim(),
        supervisor_signature: supervisorSignature.trim(),
        assessment_scores: Object.fromEntries(criteria.map((item) => [item.key, ratings[item.key] === 'not_tested' ? 'not_tested' : Number(ratings[item.key])])) as Record<ObjectiveKey, number | 'not_tested'>,
      });
      router.replace('/employer-evaluation-history');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to submit this evaluation.');
    } finally { setSaving(false); }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <EmployerBackButton />
        <Text style={styles.kicker}>STUDENT PERFORMANCE</Text><Text style={styles.title}>Submit evaluation</Text>
        <Text style={styles.subtitle}>This form is to be used as a self-assessment tool and a possible evaluation aid for discussion with your line manager and visiting tutor/supervisor. The industry supervisor will hand this form to you in a sealed envelope at the end of the training period. Rate the level of achievement of the objectives on a scale of 1 to 4, with 1 being the lowest and 4 being the highest, or select “Not tested”.</Text>
        {loading ? <Text style={styles.empty}>Loading eligible internships...</Text> : null}
        {!loading && !eligible.length ? <Text style={styles.empty}>There are no active internships awaiting an evaluation.</Text> : null}

        {eligible.length ? <>
          <Text style={styles.sectionTitle}>Student Name</Text>
          <View style={styles.eligibleList}>{eligible.map((item) => {
            const selectedItem = Number(item.internship_id) === internshipId;
            return <Pressable accessibilityRole="radio" accessibilityState={{ checked: selectedItem }} key={String(item.internship_id)} onPress={() => setInternshipId(Number(item.internship_id))} style={[styles.eligible, selectedItem && styles.eligibleSelected]}>
              <View style={styles.eligibleCopy}><Text style={styles.eligibleName}>{String(item.student_name)}</Text><Text style={styles.eligibleMeta}>{String(item.student_number)} · {String(item.internship_title)}</Text></View>
              <View style={[styles.radio, selectedItem && styles.radioSelected]} />
            </Pressable>;
          })}</View>

          <Text style={styles.sectionTitle}>Evaluation details</Text>
          <Field label="Date" onChangeText={setEvaluationDate} placeholder="YYYY-MM-DD" value={evaluationDate} />
          <Field label="Supervisor" onChangeText={setSupervisorName} value={supervisorName} />
          <Field label="Supervisor Sign & Stamp" onChangeText={setSupervisorSignature} placeholder="Signature name or stamp details" value={supervisorSignature} />

          <Text style={styles.sectionTitle}>Industry Supervisor Assessment Form</Text>
          <View style={styles.scoreHeader}>
            <Text style={styles.scoreHeaderLabel}>Objective</Text>
            <View style={styles.scoreChoices}>
              {['1', '2', '3', '4', 'Not tested'].map((label) => <Text key={label} style={[styles.scoreHeaderChoice, label === 'Not tested' && styles.notTestedHeader]}>{label}</Text>)}
            </View>
          </View>
          {criteria.map((item) => <View key={item.key} style={styles.scoreRow}>
            <Text style={styles.scoreLabel}>{item.label}</Text>
            <View style={styles.scoreChoices}>{([1, 2, 3, 4, 'not_tested'] as const).map((score) => {
              const selectedRating = ratings[item.key] === score;
              const label = score === 'not_tested' ? 'Not tested' : String(score);
              return <Pressable accessibilityLabel={`${item.label}: ${label}`} accessibilityRole="radio" accessibilityState={{ checked: selectedRating }} key={score} onPress={() => setRating(item.key, score === 'not_tested' ? 'not_tested' : score)} style={[styles.scoreChoice, score === 'not_tested' && styles.notTestedChoice, selectedRating && styles.scoreSelected]}><Text style={[styles.scoreText, selectedRating && styles.scoreTextSelected]}>{score === 'not_tested' ? 'NT' : score}</Text></Pressable>;
            })}</View>
          </View>)}
          <Text style={styles.totalScore}>Total Score: {assessmentTotal} / 40</Text>

          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable accessibilityRole="button" disabled={saving} onPress={submit} style={[styles.submit, saving && styles.disabled]}><Text style={styles.submitText}>{saving ? 'Submitting...' : 'Submit evaluation'}</Text></Pressable>
        </> : null}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

function Field({ label, value, onChangeText, placeholder }: { label: string; value: string; onChangeText: (value: string) => void; placeholder?: string }) {
  return <View style={styles.field}><Text style={styles.label}>{label}</Text><TextInput autoCapitalize="none" onChangeText={onChangeText} placeholder={placeholder} placeholderTextColor="#94A3B8" style={styles.input} value={value} /></View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 18, paddingBottom: 38 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 6 }, sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800', marginBottom: 9, marginTop: 20 },
  eligibleList: { gap: 7 }, eligible: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', padding: 11 }, eligibleSelected: { backgroundColor: colors.accentLight, borderColor: colors.accent }, eligibleCopy: { flex: 1 }, eligibleName: { color: colors.ink, fontSize: 12, fontWeight: '800' }, eligibleMeta: { color: colors.muted, fontSize: 10, marginTop: 4 }, radio: { borderColor: colors.line, borderRadius: 8, borderWidth: 1.5, height: 16, width: 16 }, radioSelected: { backgroundColor: colors.accent, borderColor: colors.accent },
  field: { marginBottom: 10 }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, minHeight: 43, paddingHorizontal: 11 }, scoreHeader: { alignItems: 'center', flexDirection: 'row', minHeight: 36, paddingHorizontal: 10 }, scoreHeaderLabel: { color: colors.muted, flex: 1, fontSize: 10, fontWeight: '700' }, scoreHeaderChoice: { color: colors.muted, fontSize: 8, fontWeight: '700', textAlign: 'center', width: 30 }, notTestedHeader: { width: 36 }, scoreRow: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', minHeight: 52, paddingHorizontal: 10 }, scoreLabel: { color: colors.ink, flex: 1, fontSize: 11, fontWeight: '600' }, scoreChoices: { flexDirection: 'row', gap: 5 }, scoreChoice: { alignItems: 'center', borderColor: colors.line, borderRadius: 5, borderWidth: 1, height: 30, justifyContent: 'center', width: 30 }, notTestedChoice: { width: 36 }, scoreSelected: { backgroundColor: colors.accent, borderColor: colors.accent }, scoreText: { color: colors.muted, fontSize: 10, fontWeight: '700' }, scoreTextSelected: { color: colors.white }, totalScore: { color: colors.ink, fontSize: 13, fontWeight: '800', marginTop: 13, textAlign: 'right' }, comments: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, height: 130, padding: 11 }, characterCount: { color: colors.muted, fontSize: 9, marginTop: 5, textAlign: 'right' },
  fileButton: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', marginTop: 13, padding: 12 }, fileMark: { color: colors.accent, fontSize: 20, marginRight: 10 }, fileCopy: { flex: 1 }, fileTitle: { color: colors.ink, fontSize: 11, fontWeight: '700' }, fileHint: { color: colors.muted, fontSize: 9, marginTop: 4 }, error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 12 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 17, paddingVertical: 14 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, disabled: { opacity: 0.55 }, empty: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 18 },
});