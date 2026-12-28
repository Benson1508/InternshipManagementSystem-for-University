import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerDashboard, getEmployerEligibleInternships, submitEmployerEvaluation, type EligibleEmployerInternship } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', danger: '#D08770' };

export default function EmployerEvaluateScreen() {
  const params = useLocalSearchParams<{ internshipId?: string | string[]; studentId?: string | string[] }>();
  const paramNumber = (value?: string | string[]) => Number(Array.isArray(value) ? value[0] : value) || 0;
  const [eligible, setEligible] = useState<EligibleEmployerInternship[]>([]);
  const [internshipId, setInternshipId] = useState(paramNumber(params.internshipId));
  const [evaluationDate, setEvaluationDate] = useState(() => {
    const today = new Date();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    return `${today.getFullYear()}-${month}-${day}`;
  });
  const [supervisorName, setSupervisorName] = useState('');
  const [supervisorSignature, setSupervisorSignature] = useState('');
  const [scores, setScores] = useState<Record<string, string>>({});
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
  const sections = selected?.assessment_form.criteria ?? [];
  const setScore = (id: string, value: string) => setScores((current) => ({ ...current, [id]: value }));
  const assessmentTotal = sections.reduce((total, item) => total + (Number(scores[item.id]) || 0), 0);

  const submit = async () => {
    if (!internshipId || !selected) { setError('Select an eligible student.'); return; }
    if (!evaluationDate || !supervisorName.trim() || !supervisorSignature.trim()) { setError('Enter the date, supervisor name, and sign/stamp details.'); return; }
    const invalidSection = sections.find((item) => {
      const value = scores[item.id]?.trim() ?? '';
      if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return true;
      const score = Number(value);
      return score < 0 || score > item.max_marks;
    });
    if (invalidSection) { setError(`Enter a score from 0 to ${invalidSection.max_marks} for ${invalidSection.label}.`); return; }
    setSaving(true); setError('');
    try {
      await submitEmployerEvaluation({
        internship_id: internshipId,
        student_id: Number(selected.student_id),
        evaluation_date: evaluationDate,
        supervisor_name: supervisorName.trim(),
        supervisor_signature: supervisorSignature.trim(),
        form_template_id: selected.assessment_template_id,
        assessment_scores: Object.fromEntries(sections.map((item) => [item.id, Number(scores[item.id])])),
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
        <Text style={styles.subtitle}>Use the current published evaluation form. Score each section between zero and its allocated maximum.</Text>
        {loading ? <Text style={styles.empty}>Loading eligible internships...</Text> : null}
        {!loading && !eligible.length ? <Text style={styles.empty}>There are no active internships awaiting an evaluation.</Text> : null}

        {eligible.length ? <>
          <Text style={styles.sectionTitle}>Student Name</Text>
          <View style={styles.eligibleList}>{eligible.map((item) => {
            const selectedItem = Number(item.internship_id) === internshipId;
            return <Pressable accessibilityRole="radio" accessibilityState={{ checked: selectedItem }} key={String(item.internship_id)} onPress={() => { setInternshipId(Number(item.internship_id)); setScores({}); }} style={[styles.eligible, selectedItem && styles.eligibleSelected]}>
              <View style={styles.eligibleCopy}><Text style={styles.eligibleName}>{String(item.student_name)}</Text><Text style={styles.eligibleMeta}>{String(item.student_number)} · {String(item.internship_title)}</Text></View>
              <View style={[styles.radio, selectedItem && styles.radioSelected]} />
            </Pressable>;
          })}</View>

          <Text style={styles.sectionTitle}>Evaluation details</Text>
          <Field label="Date" onChangeText={setEvaluationDate} placeholder="YYYY-MM-DD" value={evaluationDate} />
          <Field label="Supervisor" onChangeText={setSupervisorName} value={supervisorName} />
          <Field label="Supervisor Sign & Stamp" onChangeText={setSupervisorSignature} placeholder="Signature name or stamp details" value={supervisorSignature} />

          <Text style={styles.sectionTitle}>{selected?.assessment_form.title ?? 'Evaluation form'}</Text>
          <Text style={styles.formInstructions}>{selected?.assessment_form.instructions}</Text>
          {sections.map((item) => <View key={item.id} style={styles.scoreRow}>
            <View style={styles.scoreCopy}>
              <Text style={styles.scoreLabel}>{item.label}</Text>
              {item.description ? <Text style={styles.scoreDescription}>{item.description}</Text> : null}
            </View>
            <Text style={styles.maximum}>Max {item.max_marks}</Text>
            <TextInput
              accessibilityLabel={`${item.label} score, maximum ${item.max_marks}`}
              keyboardType="decimal-pad"
              onChangeText={(value) => setScore(item.id, value)}
              placeholder="Score"
              placeholderTextColor="#94A3B8"
              style={styles.scoreInput}
              value={scores[item.id] ?? ''}
            />
          </View>)}
          <Text style={styles.totalScore}>Total Score: {assessmentTotal.toFixed(2)} / 40</Text>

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
  field: { marginBottom: 10 }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, minHeight: 43, paddingHorizontal: 11 },
  formInstructions: { color: colors.muted, fontSize: 11, lineHeight: 17, marginBottom: 10 },
  scoreRow: { backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, borderRadius: 7, marginBottom: 8, padding: 12 },
  scoreCopy: { marginBottom: 9 },
  scoreLabel: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  scoreDescription: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 4 },
  maximum: { color: colors.muted, fontSize: 10, fontWeight: '700', marginBottom: 5 },
  scoreInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, fontSize: 13, minHeight: 42, paddingHorizontal: 10 },
  totalScore: { color: colors.ink, fontSize: 13, fontWeight: '800', marginTop: 13, textAlign: 'right' }, comments: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, height: 130, padding: 11 }, characterCount: { color: colors.muted, fontSize: 9, marginTop: 5, textAlign: 'right' },
  fileButton: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', marginTop: 13, padding: 12 }, fileMark: { color: colors.accent, fontSize: 20, marginRight: 10 }, fileCopy: { flex: 1 }, fileTitle: { color: colors.ink, fontSize: 11, fontWeight: '700' }, fileHint: { color: colors.muted, fontSize: 9, marginTop: 4 }, error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 12 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 17, paddingVertical: 14 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, disabled: { opacity: 0.55 }, empty: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 18 },
});