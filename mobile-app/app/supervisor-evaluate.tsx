import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import {
  getSupervisorEvaluation,
  submitSupervisorEvaluation,
  type SupervisorEvaluationResponse,
} from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318', success: '#4B816A' };

export default function SupervisorEvaluateScreen() {
  const params = useLocalSearchParams<{ internshipId?: string; supervisionNumber?: string }>();
  const internshipId = Number(params.internshipId);
  const supervisionNumber = Number(params.supervisionNumber);
  const validParams = Number.isInteger(internshipId) && internshipId > 0 && (supervisionNumber === 1 || supervisionNumber === 2);
  const [data, setData] = useState<SupervisorEvaluationResponse | null>(null);
  const [scores, setScores] = useState<Record<string, string>>({});
  const [remarks, setRemarks] = useState<Record<string, string>>({});
  const [generalRemarks, setGeneralRemarks] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  useEffect(() => {
    if (!validParams) return;
    let active = true;
    getSupervisorEvaluation(internshipId, supervisionNumber as 1 | 2)
      .then((response) => {
        if (!active) return;
        setData(response);
        setScores(Object.fromEntries(response.form.criteria.map((criterion) => [
          criterion.id,
          response.evaluation?.responses[criterion.id]?.score ?? '',
        ])));
        setRemarks(Object.fromEntries(response.form.criteria.map((criterion) => [
          criterion.id,
          response.evaluation?.responses[criterion.id]?.remark ?? '',
        ])));
        setGeneralRemarks(response.evaluation?.general_remarks ?? '');
      })
      .catch((requestError) => {
        if (active) setError(requestError instanceof Error ? requestError.message : 'Unable to load the evaluation form.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, [internshipId, supervisionNumber, validParams]);

  const sections = data?.form.criteria ?? [];
  const total = sections.reduce((sum, criterion) => sum + (Number(scores[criterion.id]) || 0), 0);
  const updateScore = (id: string, value: string) => setScores((current) => ({ ...current, [id]: value }));
  const updateRemark = (id: string, value: string) => setRemarks((current) => ({ ...current, [id]: value }));

  const submit = async () => {
    if (!data || !data.can_submit) return;
    setError('');
    setMessage('');
    const invalidSection = sections.find((criterion) => {
      const value = scores[criterion.id]?.trim() ?? '';
      if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return true;
      const score = Number(value);
      return score < 0 || score > criterion.max_marks;
    });
    if (invalidSection) {
      setError(`Enter a score from 0 to ${invalidSection.max_marks} for ${invalidSection.label}.`);
      return;
    }
    if (sections.some((criterion) => (remarks[criterion.id] ?? '').length > 1000)) {
      setError('Section remarks must be 1,000 characters or fewer.');
      return;
    }
    if (generalRemarks.length > 3000) {
      setError('General remarks must be 3,000 characters or fewer.');
      return;
    }
    setSaving(true);
    try {
      const saved = await submitSupervisorEvaluation({
        internship_id: internshipId,
        supervision_number: supervisionNumber as 1 | 2,
        form_template_id: data.form_template_id,
        scores: Object.fromEntries(sections.map((criterion) => [criterion.id, Number(scores[criterion.id])])),
        remarks,
        general_remarks: generalRemarks,
      });
      setMessage(saved.message);
      setData((current) => current ? {
        ...current,
        can_submit: true,
        evaluation: {
          evaluation_id: saved.evaluation_id,
          status: 'draft',
          review_reason: null,
          general_remarks: generalRemarks,
          responses: Object.fromEntries(sections.map((criterion) => [criterion.id, {
            score: scores[criterion.id],
            remark: remarks[criterion.id] ?? '',
          }])),
        },
      } : current);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to save the evaluation.');
    } finally {
      setSaving(false);
    }
  };

  const readOnly = !data?.can_submit;
  const status = data?.evaluation?.status;

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹ Student details</Text></Pressable>
        <Text style={styles.kicker}>UNIVERSITY SUPERVISOR</Text>
        <Text style={styles.title}>{data?.supervision_label ?? 'Supervision'} evaluation</Text>
        {data ? <View style={styles.studentCard}>
          <Text style={styles.studentName}>{data.assignment.student_name}</Text>
          <Text style={styles.meta}>{data.assignment.student_number}{data.assignment.course ? ` · ${data.assignment.course}` : ''}</Text>
          <Text style={styles.meta}>{data.assignment.internship_title} · {data.assignment.company_name}</Text>
          <Text style={styles.meta}>Supervisor: {data.supervisor.full_name}</Text>
        </View> : null}
        {validParams && loading ? <Text style={styles.empty}>Loading evaluation form...</Text> : null}
        {!validParams ? <Text accessibilityRole="alert" style={styles.error}>Invalid internship or supervision round.</Text> : null}
        {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
        {message ? <Text accessibilityRole="alert" style={styles.message}>{message}</Text> : null}

        {data ? <>
          {status ? <View style={styles.notice}>
            <Text style={styles.noticeTitle}>Evaluation {status}</Text>
            {data.evaluation?.review_reason ? <Text style={styles.meta}>Administrator feedback: {data.evaluation.review_reason}</Text> : null}
          </View> : null}
          <View style={styles.formHeader}>
            <Text style={styles.formTitle}>{data.form.title}</Text>
            <Text style={styles.instructions}>{data.form.instructions}</Text>
          </View>
          <View style={styles.details}>
            <Detail label="Registration number" value={data.assignment.registration_number || data.assignment.student_number} />
            <Detail label="Location" value={data.assignment.location} />
            <Detail label="Faculty" value={data.assignment.faculty_name} />
          </View>
          {sections.map((criterion) => <View key={criterion.id} style={styles.section}>
            <Text style={styles.sectionTitle}>{criterion.label}</Text>
            {criterion.description ? <Text style={styles.description}>{criterion.description}</Text> : null}
            <Text style={styles.maximum}>Maximum score: {criterion.max_marks}</Text>
            <TextInput
              accessibilityLabel={`${criterion.label} score, maximum ${criterion.max_marks}`}
              editable={!readOnly}
              keyboardType="decimal-pad"
              onChangeText={(value) => updateScore(criterion.id, value)}
              placeholder="Score"
              placeholderTextColor="#94A3B8"
              style={[styles.input, readOnly && styles.inputReadOnly]}
              value={scores[criterion.id] ?? ''}
            />
            <Text style={styles.label}>Section remarks</Text>
            <TextInput
              editable={!readOnly}
              maxLength={1000}
              multiline
              onChangeText={(value) => updateRemark(criterion.id, value)}
              placeholder="Optional remarks"
              placeholderTextColor="#94A3B8"
              style={[styles.input, styles.multiline, readOnly && styles.inputReadOnly]}
              value={remarks[criterion.id] ?? ''}
            />
          </View>)}
          <View style={styles.total}><Text style={styles.totalLabel}>Total score</Text><Text style={styles.totalValue}>{total.toFixed(2)} / 40</Text></View>
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>General remarks</Text>
            <TextInput editable={!readOnly} maxLength={3000} multiline onChangeText={setGeneralRemarks} style={[styles.input, styles.multiline, readOnly && styles.inputReadOnly]} value={generalRemarks} />
          </View>
          {data.can_submit ? <Pressable accessibilityRole="button" disabled={saving} onPress={submit} style={[styles.submit, saving && styles.disabled]}><Text style={styles.submitText}>{saving ? 'Saving...' : 'Save Evaluation'}</Text></Pressable> : null}
        </> : null}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

function Detail({ label, value }: { label: string; value: string | null }) {
  return <View style={styles.detailRow}><Text style={styles.detailLabel}>{label}</Text><Text style={styles.detailValue}>{value || '—'}</Text></View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 12, fontWeight: '700' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 16 },
  title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 5 },
  studentCard: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 12, padding: 12 },
  studentName: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 4 },
  empty: { color: colors.muted, fontSize: 12, marginTop: 15 },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 12 },
  message: { backgroundColor: '#E7F2EB', borderRadius: 6, color: colors.success, fontSize: 11, lineHeight: 16, marginTop: 12, padding: 9 },
  notice: { backgroundColor: '#FFF8E8', borderColor: '#F1DEB4', borderRadius: 7, borderWidth: 1, marginTop: 12, padding: 11 },
  noticeTitle: { color: colors.ink, fontSize: 11, fontWeight: '800', textTransform: 'capitalize' },
  formHeader: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 12, padding: 13 },
  formTitle: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  instructions: { color: colors.muted, fontSize: 10, lineHeight: 16, marginTop: 7 },
  details: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 10, paddingHorizontal: 12 },
  detailRow: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 8 },
  detailLabel: { color: colors.muted, fontSize: 9, fontWeight: '700' },
  detailValue: { color: colors.ink, fontSize: 11, marginTop: 3 },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 10, padding: 12 },
  sectionTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' },
  description: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 5 },
  maximum: { color: colors.accent, fontSize: 10, fontWeight: '700', marginTop: 8 },
  label: { color: colors.muted, fontSize: 9, fontWeight: '700', marginBottom: 5, marginTop: 10 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, fontSize: 11, paddingHorizontal: 9, paddingVertical: 9 },
  inputReadOnly: { backgroundColor: colors.paper },
  multiline: { minHeight: 56, textAlignVertical: 'top' },
  total: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', justifyContent: 'space-between', marginTop: 10, padding: 13 },
  totalLabel: { color: colors.ink, fontSize: 11, fontWeight: '700' },
  totalValue: { color: colors.accent, fontSize: 15, fontWeight: '800' },
  submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 12, padding: 13 },
  submitText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  disabled: { opacity: 0.5 },
});
