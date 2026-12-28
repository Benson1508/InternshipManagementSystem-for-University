import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import {
  getAdminEvaluationFormTemplate,
  publishAdminEvaluationFormTemplate,
  type AdminEvaluationFormTemplateResponse,
  type EvaluationFormCriterion,
  type EvaluationFormTemplate,
  type EvaluationFormType,
} from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#D08770', success: '#4B816A' };
const formTypes: { id: EvaluationFormType; label: string; maximum: number }[] = [
  { id: 'employer', label: 'Employer evaluation', maximum: 40 },
  { id: 'university_supervisor', label: 'University supervisor', maximum: 40 },
  { id: 'presentation', label: 'Presentation scoresheet', maximum: 60 },
];
type CriterionDraft = Omit<EvaluationFormCriterion, 'max_marks'> & { max_marks: string };
type TemplateDraft = Omit<EvaluationFormTemplate, 'criteria'> & { criteria: CriterionDraft[] };

function toDraft(template: EvaluationFormTemplate): TemplateDraft {
  return {
    ...template,
    criteria: template.criteria.map((criterion) => ({ ...criterion, max_marks: String(criterion.max_marks) })),
  };
}

function toTemplate(template: TemplateDraft): EvaluationFormTemplate {
  return {
    ...template,
    criteria: template.criteria.map((criterion) => ({ ...criterion, max_marks: Number(criterion.max_marks) })),
  };
}

export default function AdminEvaluationTemplatesScreen() {
  const [formType, setFormType] = useState<EvaluationFormType>('employer');
  const [scopeFacultyId, setScopeFacultyId] = useState(0);
  const [data, setData] = useState<AdminEvaluationFormTemplateResponse | null>(null);
  const [template, setTemplate] = useState<TemplateDraft | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  useEffect(() => {
    let active = true;
    getAdminEvaluationFormTemplate(formType, scopeFacultyId)
      .then((response) => {
        if (!active) return;
        setData(response);
        setTemplate(toDraft(response.template));
      })
      .catch((requestError) => {
        if (active) setError(requestError instanceof Error ? requestError.message : 'Unable to load the evaluation form.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, [formType, scopeFacultyId]);

  const selectedForm = formTypes.find((item) => item.id === formType) || formTypes[0];
  const criteria = template?.criteria ?? [];
  const allocatedMarks = criteria.reduce((sum, criterion) => sum + (Number(criterion.max_marks) || 0), 0);

  const updateTemplate = (patch: Partial<TemplateDraft>) => {
    setTemplate((current) => current ? { ...current, ...patch } : current);
  };
  const updateCriterion = (index: number, patch: Partial<CriterionDraft>) => {
    setTemplate((current) => current ? {
      ...current,
      criteria: current.criteria.map((criterion, criterionIndex) => criterionIndex === index
        ? { ...criterion, ...patch }
        : criterion),
    } : current);
  };
  const moveCriterion = (index: number, offset: -1 | 1) => {
    setTemplate((current) => {
      if (!current) return current;
      const target = index + offset;
      if (target < 0 || target >= current.criteria.length) return current;
      const next = [...current.criteria];
      [next[index], next[target]] = [next[target], next[index]];
      return { ...current, criteria: next };
    });
  };
  const changeForm = (nextType: EvaluationFormType) => {
    if (nextType === formType) return;
    setLoading(true);
    setData(null);
    setTemplate(null);
    setError('');
    setMessage('');
    setFormType(nextType);
  };
  const changeScope = (nextScope: number) => {
    if (nextScope === scopeFacultyId) return;
    setLoading(true);
    setData(null);
    setTemplate(null);
    setError('');
    setMessage('');
    setScopeFacultyId(nextScope);
  };

  const publish = async () => {
    setError('');
    setMessage('');
    if (!template || !template.title.trim() || !template.instructions.trim()) {
      setError('Form title and instructions cannot be blank.');
      return;
    }
    if (criteria.length < 1 || criteria.length > 30 || criteria.some((criterion) => !criterion.label.trim() || !/^\d+(?:\.\d{1,2})?$/.test(criterion.max_marks))) {
      setError('Use 1–30 sections. Each section needs a title and a valid mark allocation.');
      return;
    }
    if (Math.abs(Math.round(allocatedMarks * 100) / 100 - selectedForm.maximum) > 0.001) {
      setError(`Section marks must add up to exactly ${selectedForm.maximum}.`);
      return;
    }
    setSaving(true);
    try {
      const response = await publishAdminEvaluationFormTemplate(formType, scopeFacultyId, toTemplate(template));
      setTemplate(toDraft(response.template));
      setMessage(response.message);
      setData((current) => current ? {
        ...current,
        form_template_id: response.form_template_id,
        published_scope_faculty_id: current.scope_faculty_id,
        version: response.version,
      } : current);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to publish the evaluation form.');
    } finally {
      setSaving(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹ Admin dashboard</Text></Pressable>
      <Text style={styles.kicker}>ADMINISTRATION</Text>
      <Text style={styles.title}>Evaluation form templates</Text>
      <Text style={styles.subtitle}>Edit and publish forms for future evaluations. Previously submitted evaluations keep their saved form version.</Text>

      <Text style={styles.label}>Evaluation form</Text>
      <View style={styles.choices}>{formTypes.map((item) => <Pressable accessibilityRole="button" key={item.id} onPress={() => changeForm(item.id)} style={[styles.choice, formType === item.id && styles.choiceActive]}><Text style={[styles.choiceText, formType === item.id && styles.choiceTextActive]}>{item.label}</Text></Pressable>)}</View>

      {data?.admin_scope === 'main' ? <>
        <Text style={styles.label}>Apply to</Text>
        <View style={styles.choices}>
          <Pressable accessibilityRole="button" onPress={() => changeScope(0)} style={[styles.choice, scopeFacultyId === 0 && styles.choiceActive]}><Text style={[styles.choiceText, scopeFacultyId === 0 && styles.choiceTextActive]}>Global default</Text></Pressable>
          {data.faculties.map((faculty) => <Pressable accessibilityRole="button" key={faculty.faculty_id} onPress={() => changeScope(faculty.faculty_id)} style={[styles.choice, scopeFacultyId === faculty.faculty_id && styles.choiceActive]}><Text style={[styles.choiceText, scopeFacultyId === faculty.faculty_id && styles.choiceTextActive]}>{faculty.faculty_name}</Text></Pressable>)}
        </View>
      </> : null}

      {data ? <View style={styles.revision}>
        <Text style={styles.revisionText}>{data.version > 0 ? `Published version ${data.version}` : 'Built-in form · no custom version published'}</Text>
        {data.scope_faculty_id > 0 && data.published_scope_faculty_id === 0 ? <Text style={styles.revisionHint}>This faculty currently inherits the global form. Publishing creates a faculty-specific version.</Text> : null}
        <Text style={styles.revisionHint}>All section allocations must total {selectedForm.maximum} marks.</Text>
      </View> : null}

      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {message ? <Text accessibilityRole="alert" style={styles.message}>{message}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading evaluation form...</Text> : null}
      {!loading && template ? <>
        <View style={styles.editor}>
          <Text style={styles.label}>Form title</Text>
          <TextInput value={template.title} onChangeText={(title) => updateTemplate({ title })} maxLength={140} style={styles.input} />
          <Text style={styles.label}>Instructions</Text>
          <TextInput value={template.instructions} onChangeText={(instructions) => updateTemplate({ instructions })} maxLength={1000} multiline style={[styles.input, styles.multiline]} />
        </View>
        {criteria.map((criterion, index) => <View key={criterion.id} style={styles.section}>
          <View style={styles.sectionHeading}>
            <Text style={styles.sectionTitle}>Section {index + 1}</Text>
            <Pressable accessibilityRole="button" disabled={criteria.length <= 1} onPress={() => setTemplate((current) => current ? { ...current, criteria: current.criteria.filter((_, sectionIndex) => sectionIndex !== index) } : current)}>
              <Text style={[styles.remove, criteria.length <= 1 && styles.disabledText]}>Remove</Text>
            </Pressable>
          </View>
          <Text style={styles.label}>Section title</Text>
          <TextInput value={criterion.label} onChangeText={(label) => updateCriterion(index, { label })} maxLength={160} style={styles.input} />
          <Text style={styles.label}>Section instructions</Text>
          <TextInput value={criterion.description} onChangeText={(description) => updateCriterion(index, { description })} maxLength={500} multiline style={[styles.input, styles.multilineSmall]} />
          <Text style={styles.label}>Marks allocated</Text>
          <TextInput value={criterion.max_marks} onChangeText={(value) => updateCriterion(index, { max_marks: value })} keyboardType="decimal-pad" maxLength={8} style={styles.input} />
          <View style={styles.sectionControls}>
            <Pressable accessibilityRole="button" disabled={index === 0} onPress={() => moveCriterion(index, -1)}><Text style={[styles.move, index === 0 && styles.disabledText]}>Move up</Text></Pressable>
            <Pressable accessibilityRole="button" disabled={index === criteria.length - 1} onPress={() => moveCriterion(index, 1)}><Text style={[styles.move, index === criteria.length - 1 && styles.disabledText]}>Move down</Text></Pressable>
          </View>
        </View>)}
        <Text style={styles.count}>Allocated marks: {allocatedMarks.toFixed(2)} / {selectedForm.maximum}</Text>
        <Pressable accessibilityRole="button" disabled={criteria.length >= 30} onPress={() => setTemplate((current) => current ? {
          ...current,
          criteria: [...current.criteria, {
            id: `section_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`,
            label: '',
            description: '',
            max_marks: '1',
          }],
        } : current)} style={[styles.secondaryButton, criteria.length >= 30 && styles.disabledButton]}>
          <Text style={styles.secondaryButtonText}>Add section</Text>
        </Pressable>
        <Pressable accessibilityRole="button" disabled={saving} onPress={publish} style={[styles.publishButton, saving && styles.disabledButton]}>
          <Text style={styles.publishText}>{saving ? 'Publishing...' : 'Publish revised form'}</Text>
        </Pressable>
      </> : null}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 12, fontWeight: '700' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 16 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 5 },
  subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 7 },
  label: { color: colors.muted, fontSize: 10, fontWeight: '700', marginBottom: 5, marginTop: 12 },
  choices: { flexDirection: 'row', flexWrap: 'wrap', gap: 7, marginTop: 5 },
  choice: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 },
  choiceActive: { backgroundColor: colors.accent, borderColor: colors.accent },
  choiceText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  choiceTextActive: { color: colors.white },
  revision: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 12, padding: 11 },
  revisionText: { color: colors.ink, fontSize: 11, fontWeight: '800' },
  revisionHint: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 5 },
  editor: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 13, padding: 13 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, fontSize: 12, paddingHorizontal: 9, paddingVertical: 9 },
  multiline: { minHeight: 80, textAlignVertical: 'top' },
  multilineSmall: { minHeight: 56, textAlignVertical: 'top' },
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 10, padding: 13 },
  sectionHeading: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' },
  sectionTitle: { color: colors.ink, fontSize: 13, fontWeight: '800' },
  remove: { color: colors.danger, fontSize: 10, fontWeight: '700', paddingVertical: 5 },
  sectionControls: { flexDirection: 'row', gap: 18, marginTop: 7 },
  move: { color: colors.accent, fontSize: 10, fontWeight: '700', paddingVertical: 5 },
  disabledText: { opacity: 0.4 },
  count: { color: colors.muted, fontSize: 10, marginTop: 12, textAlign: 'right' },
  secondaryButton: { alignItems: 'center', backgroundColor: colors.light, borderRadius: 6, marginTop: 10, padding: 11 },
  secondaryButtonText: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  publishButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 6, marginTop: 9, padding: 13 },
  publishText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  disabledButton: { opacity: 0.45 },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 12 },
  message: { backgroundColor: '#E7F2EB', borderRadius: 6, color: colors.success, fontSize: 11, lineHeight: 16, marginTop: 12, padding: 9 },
  empty: { color: colors.muted, fontSize: 12, paddingVertical: 18 },
});
