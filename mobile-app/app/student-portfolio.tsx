import { useEffect, useState } from 'react';
import { Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import DateTimePicker from '@react-native-community/datetimepicker';
import { router } from 'expo-router';
import { addStudentPortfolioEntry, getStudentPortfolio } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B45F4B', success: '#4B816A' };
type Entry = Record<string, string | number | null>;
const formatDate = (date: Date) => [
  date.getFullYear(),
  String(date.getMonth() + 1).padStart(2, '0'),
  String(date.getDate()).padStart(2, '0'),
].join('-');

export default function StudentPortfolioScreen() {
  const [student, setStudent] = useState<Record<string, string | number | null>>({});
  const [entries, setEntries] = useState<Entry[]>([]);
  const [completedCount, setCompletedCount] = useState(0);
  const [entryType, setEntryType] = useState<'achievement'|'project'|'skill'|'certificate'|'reflection'>('achievement');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [occurredOn, setOccurredOn] = useState(new Date());
  const [showDatePicker, setShowDatePicker] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const load = () => getStudentPortfolio().then((r) => { setStudent(r.student); setEntries(r.entries); setCompletedCount(r.completed_count); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load portfolio.'));
  useEffect(() => { load(); }, []);
  const submit = async () => {
    setError(''); setMessage('');
    if (title.trim().length < 3 || description.trim().length < 5) { setError('Enter a title and meaningful description.'); return; }
    try {
      const result = await addStudentPortfolioEntry({ entry_type: entryType, title: title.trim(), description: description.trim(), occurred_on: formatDate(occurredOn) });
      setMessage(result.message); setTitle(''); setDescription(''); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to add portfolio entry.'); }
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><Text style={styles.title}>Internship Portfolio</Text></View>
    <ScrollView contentContainerStyle={styles.content}>
      <View style={styles.summary}><Text style={styles.name}>{String(student.full_name || 'Student')}</Text><Text style={styles.meta}>{String(student.course || '')} · {completedCount} completed internship(s)</Text><Text style={styles.skills}>Skills: {String(student.skills || 'No skills recorded yet')}</Text></View>
      <Text style={styles.section}>Add entry</Text>
      <View style={styles.types}>{(['achievement','project','skill','certificate','reflection'] as const).map((type) => <Pressable key={type} onPress={() => setEntryType(type)} style={[styles.type, entryType === type && styles.typeActive]}><Text style={styles.typeText}>{type}</Text></Pressable>)}</View>
      <Text style={styles.label}>Title</Text><TextInput value={title} onChangeText={setTitle} style={styles.input} placeholder="Entry title" placeholderTextColor="#94A3B8" />
      <Text style={styles.label}>Date</Text>
      {Platform.OS === 'web' ? (
        <input
          type="date"
          value={formatDate(occurredOn)}
          onChange={(event) => {
            const nextDate = new Date(`${event.target.value}T00:00:00`);
            if (!Number.isNaN(nextDate.getTime())) setOccurredOn(nextDate);
          }}
          style={{ borderColor: '#E3E9F0', borderRadius: 7, borderWidth: 1, color: '#2F3B52', padding: 11, width: '100%' }}
        />
      ) : (
        <>
          <Pressable onPress={() => setShowDatePicker(true)} style={styles.input}><Text style={{ color: '#2F3B52' }}>{formatDate(occurredOn)}</Text></Pressable>
          {showDatePicker ? <DateTimePicker
            value={occurredOn}
            mode="date"
            display={Platform.OS === 'ios' ? 'spinner' : 'default'}
            onChange={(_event, selectedDate) => {
              setShowDatePicker(false);
              if (selectedDate) setOccurredOn(selectedDate);
            }}
          /> : null}
        </>
      )}
      <Text style={styles.label}>Description</Text><TextInput value={description} onChangeText={setDescription} style={[styles.input, styles.textArea]} multiline numberOfLines={5} placeholder="What did you achieve or learn?" placeholderTextColor="#94A3B8" />
      {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.message}>{message}</Text> : null}
      <Pressable onPress={submit} style={styles.submit}><Text style={styles.submitText}>Add entry</Text></Pressable>
      <Text style={styles.section}>My entries</Text>
      {entries.length === 0 ? <Text style={styles.empty}>No portfolio entries yet.</Text> : null}
      {entries.map((entry) => <View key={String(entry.entry_id)} style={styles.entry}><Text style={styles.entryTitle}>{String(entry.title)}</Text><Text style={styles.entryType}>{String(entry.entry_type)}</Text><Text style={styles.entryDescription}>{String(entry.description)}</Text></View>)}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 }, back: { color: colors.accent, fontSize: 32, marginRight: 12 }, title: { color: colors.ink, fontSize: 20, fontWeight: '800' }, content: { padding: 16, paddingBottom: 35 },
  summary: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, padding: 15 }, name: { color: colors.ink, fontSize: 16, fontWeight: '800' }, meta: { color: colors.accent, fontSize: 11, marginTop: 5 }, skills: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 8 }, section: { color: colors.ink, fontSize: 16, fontWeight: '800', marginBottom: 10, marginTop: 20 }, types: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, type: { borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginBottom: 5, paddingHorizontal: 9, paddingVertical: 7 }, typeActive: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, typeText: { color: colors.ink, fontSize: 10, textTransform: 'capitalize' }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6, marginTop: 10 }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 11 }, textArea: { minHeight: 110, textAlignVertical: 'top' }, error: { color: colors.danger, fontSize: 12, marginTop: 10 }, message: { color: colors.success, fontSize: 12, marginTop: 10 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 12, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, empty: { color: colors.muted, fontSize: 12 }, entry: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 8, padding: 13 }, entryTitle: { color: colors.ink, fontSize: 13, fontWeight: '800' }, entryType: { color: colors.accent, fontSize: 10, fontWeight: '800', marginTop: 4, textTransform: 'capitalize' }, entryDescription: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 7 },
});
