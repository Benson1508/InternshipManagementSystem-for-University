import { useState } from 'react';
import { router, useLocalSearchParams } from 'expo-router';
import * as DocumentPicker from 'expo-document-picker';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { applyForOpportunity } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#D08770' };
const requiredDocuments = [
  { key: 'academic_details', label: 'Academic details (transcript/results slip)' },
  { key: 'application_letter', label: 'Application letter' },
  { key: 'id_document', label: 'ID document' },
] as const;
type PickedFile = { uri: string; name: string; mimeType?: string | null; size?: number | null };

export default function StudentApplyScreen() {
  const { opportunityId, title, company } = useLocalSearchParams<{ opportunityId: string; title: string; company: string }>();
  const [files, setFiles] = useState<Record<string, PickedFile>>({});
  const [coverNote, setCoverNote] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const pickFile = async (key: string) => {
    const result = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png'], copyToCacheDirectory: true });
    if (!result.canceled && result.assets[0]) {
      const file = result.assets[0];
      setFiles((current) => ({ ...current, [key]: { uri: file.uri, name: file.name, mimeType: file.mimeType, size: file.size } }));
    }
  };

  const submit = async () => {
    if (requiredDocuments.some(({ key }) => !files[key])) {
      setError('Attach academic details, an application letter, and an ID document.');
      return;
    }
    setLoading(true);
    setError('');
    try {
      const data = new FormData();
      data.append('opportunity_id', String(opportunityId));
      data.append('cover_note', coverNote);
      for (const { key } of requiredDocuments) {
        const file = files[key];
        data.append(key, { uri: file.uri, name: file.name, type: file.mimeType || 'application/octet-stream' } as unknown as Blob);
      }
      await applyForOpportunity(data);
      router.replace('/student-applications');
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Could not submit application.');
    } finally {
      setLoading(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={() => router.back()}><Text style={styles.back}>‹ Opportunities</Text></Pressable>
        <Text style={styles.kicker}>APPLICATION</Text>
        <Text style={styles.title}>{String(title || 'Opportunity')}</Text>
        <Text style={styles.subtitle}>{String(company || '')}</Text>
        <Text style={styles.label}>Cover note (optional)</Text>
        <TextInput value={coverNote} onChangeText={setCoverNote} multiline maxLength={3000} placeholder="Introduce yourself and explain your interest" placeholderTextColor="#94A3B8" style={[styles.input, styles.multiline]} />
        <Text style={styles.sectionLabel}>Required documents</Text>
        {requiredDocuments.map(({ key, label }) => <Pressable key={key} onPress={() => pickFile(key)} style={styles.fileButton}><View style={styles.fileIcon}><Text style={styles.fileGlyph}>＋</Text></View><View style={styles.fileCopy}><Text style={styles.fileLabel}>{label}</Text><Text style={styles.fileName}>{files[key]?.name || 'PDF, DOC, DOCX, JPG or PNG · max 5 MB'}</Text></View></Pressable>)}
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <Pressable disabled={loading} onPress={submit} style={styles.submit}><Text style={styles.submitText}>{loading ? 'Submitting...' : 'Submit application'}</Text></Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({ safe: { backgroundColor: colors.paper, flex: 1 }, flex: { flex: 1 }, content: { padding: 19, paddingBottom: 40 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.4 }, title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 8 }, subtitle: { color: colors.muted, fontSize: 13, marginTop: 5 }, label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginBottom: 7, marginTop: 22 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, color: colors.ink, padding: 12 }, multiline: { minHeight: 92, textAlignVertical: 'top' }, sectionLabel: { color: colors.ink, fontSize: 14, fontWeight: '800', marginBottom: 9, marginTop: 22 }, fileButton: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, flexDirection: 'row', marginBottom: 8, padding: 12 }, fileIcon: { alignItems: 'center', backgroundColor: '#F3E7D5', borderRadius: 7, height: 38, justifyContent: 'center', width: 38 }, fileGlyph: { color: colors.accent, fontSize: 23 }, fileCopy: { flex: 1, marginLeft: 11 }, fileLabel: { color: colors.ink, fontSize: 12, fontWeight: '700' }, fileName: { color: colors.muted, fontSize: 10, marginTop: 4 }, error: { color: colors.danger, fontSize: 12, lineHeight: 18, marginTop: 12 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 8, marginTop: 22, padding: 14 }, submitText: { color: colors.white, fontSize: 13, fontWeight: '800' } });
