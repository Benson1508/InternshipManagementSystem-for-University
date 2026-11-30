import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { FacultyLogbookSection, getAdminFacultyLogbookTemplate, saveAdminFacultyLogbookTemplate } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#D08770', success: '#4B816A' };

export default function AdminLogbookTemplateScreen() {
  const [facultyName, setFacultyName] = useState('');
  const [sections, setSections] = useState<FacultyLogbookSection[]>([]);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    getAdminFacultyLogbookTemplate()
      .then((response) => {
        setFacultyName(response.faculty_name);
        setSections(response.sections);
      })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load the logbook format.'))
      .finally(() => setLoading(false));
  }, []);

  const updateSection = (sectionIndex: number, patch: Partial<FacultyLogbookSection>) => {
    setSections((current) => current.map((section, index) => index === sectionIndex ? { ...section, ...patch } : section));
  };
  const updateField = (sectionIndex: number, fieldIndex: number, label: string) => {
    setSections((current) => current.map((section, index) => index === sectionIndex
      ? { ...section, fields: section.fields.map((field, questionIndex) => questionIndex === fieldIndex ? { ...field, label } : field) }
      : section));
  };
  const questionCount = sections.reduce((total, section) => total + section.fields.length, 0);

  const save = async () => {
    setError('');
    setMessage('');
    if (sections.length < 1 || sections.length > 10 || sections.some((section) => section.fields.length < 1 || section.fields.length > 20) || questionCount > 60) {
      setError('Use 1–10 sections, 1–20 questions per section, and no more than 60 questions total.');
      return;
    }
    if (sections.some((section) => !section.title.trim() || section.fields.some((field) => !field.label.trim()))) {
      setError('Section headings and questions cannot be blank.');
      return;
    }
    setSaving(true);
    try {
      const response = await saveAdminFacultyLogbookTemplate(sections);
      setSections(response.sections);
      setMessage(response.message);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to save the logbook format.');
    } finally {
      setSaving(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹ Admin dashboard</Text></Pressable>
      <Text style={styles.kicker}>FACULTY ADMINISTRATION</Text>
      <Text style={styles.title}>Faculty logbook format</Text>
      <Text style={styles.subtitle}>{facultyName ? `${facultyName} · ` : ''}Customize the weekly logbook sections and questions used by students in your faculty.</Text>
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {message ? <Text accessibilityRole="alert" style={styles.message}>{message}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading logbook format...</Text> : sections.map((section, sectionIndex) => <View key={`section-${sectionIndex}`} style={styles.section}>
        <View style={styles.sectionHeading}>
          <Text style={styles.sectionTitle}>Section {sectionIndex + 1}</Text>
          <Pressable accessibilityRole="button" disabled={sections.length <= 1} onPress={() => setSections((current) => current.filter((_, index) => index !== sectionIndex))}>
            <Text style={[styles.remove, sections.length <= 1 && styles.disabledText]}>Remove section</Text>
          </Pressable>
        </View>
        <Text style={styles.label}>Section heading</Text>
        <TextInput value={section.title} onChangeText={(title) => updateSection(sectionIndex, { title })} maxLength={120} style={styles.input} />
        {section.fields.map((field, fieldIndex) => <View key={field.key || `field-${sectionIndex}-${fieldIndex}`} style={styles.question}>
          <Text style={styles.label}>Question {fieldIndex + 1}</Text>
          <TextInput value={field.label} onChangeText={(label) => updateField(sectionIndex, fieldIndex, label)} maxLength={300} style={styles.input} />
          <Pressable accessibilityRole="button" disabled={section.fields.length <= 1} onPress={() => updateSection(sectionIndex, { fields: section.fields.filter((_, index) => index !== fieldIndex) })}>
            <Text style={[styles.remove, section.fields.length <= 1 && styles.disabledText]}>Remove question</Text>
          </Pressable>
        </View>)}
        <Pressable
          accessibilityRole="button"
          disabled={section.fields.length >= 20 || questionCount >= 60}
          onPress={() => updateSection(sectionIndex, { fields: [...section.fields, { key: '', label: '' }] })}
          style={[styles.secondaryButton, (section.fields.length >= 20 || questionCount >= 60) && styles.disabledButton]}
        >
          <Text style={styles.secondaryButtonText}>Add question</Text>
        </Pressable>
      </View>)}
      {!loading && sections.length === 0 ? <Text style={styles.empty}>No logbook sections are configured.</Text> : null}
      {!loading ? <View style={styles.actions}>
        <Pressable accessibilityRole="button" disabled={sections.length >= 10} onPress={() => setSections((current) => [...current, { title: '', fields: [{ key: '', label: '' }] }])} style={[styles.secondaryButton, sections.length >= 10 && styles.disabledButton]}>
          <Text style={styles.secondaryButtonText}>Add section</Text>
        </Pressable>
        <Text style={styles.count}>{questionCount} / 60 questions</Text>
        <Pressable accessibilityRole="button" disabled={saving} onPress={save} style={[styles.saveButton, saving && styles.disabledButton]}>
          <Text style={styles.saveButtonText}>{saving ? 'Saving...' : 'Save logbook format'}</Text>
        </Pressable>
      </View> : null}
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
  section: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 15, padding: 13 },
  sectionHeading: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' },
  sectionTitle: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  label: { color: colors.muted, fontSize: 10, fontWeight: '700', marginBottom: 5, marginTop: 12 },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, paddingHorizontal: 9, paddingVertical: 9 },
  question: { borderTopColor: colors.line, borderTopWidth: 1, marginTop: 13, paddingTop: 2 },
  remove: { color: colors.danger, fontSize: 10, fontWeight: '700', paddingVertical: 8 },
  disabledText: { opacity: 0.4 },
  secondaryButton: { alignItems: 'center', backgroundColor: colors.light, borderRadius: 6, marginTop: 11, padding: 10 },
  secondaryButtonText: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  actions: { gap: 8, marginTop: 15 },
  count: { color: colors.muted, fontSize: 10, textAlign: 'right' },
  saveButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 6, padding: 12 },
  saveButtonText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  disabledButton: { opacity: 0.45 },
  error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 12 },
  message: { backgroundColor: '#E7F2EB', borderRadius: 6, color: colors.success, fontSize: 11, lineHeight: 16, marginTop: 12, padding: 9 },
  empty: { color: colors.muted, fontSize: 12, paddingVertical: 18 },
});
