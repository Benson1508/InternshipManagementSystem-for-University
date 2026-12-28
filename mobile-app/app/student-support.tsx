import { useEffect, useState } from 'react';
import { Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { getStudentSupport, submitStudentSupport } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B45F4B', success: '#4B816A' };
type SupportReply = { reply_body: string; created_at: string; admin_name: string | null };
type SupportRequest = Record<string, string | number | SupportReply[] | null>;
type FAQ = { question: string; answer: string };

export default function StudentSupportScreen() {
  const [requests, setRequests] = useState<SupportRequest[]>([]);
  const [faqs, setFaqs] = useState<FAQ[]>([]);
  const [subject, setSubject] = useState('');
  const [category, setCategory] = useState('technical');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const load = () => getStudentSupport().then((r) => { setRequests(r.requests); setFaqs(r.faqs); }).catch((e) => setError(e instanceof Error ? e.message : 'Unable to load support.'));
  useEffect(() => { load(); }, []);
  const submit = async () => {
    setError(''); setSuccess('');
    if (subject.trim().length < 5 || message.trim().length < 10) { setError('Enter a subject and detailed message.'); return; }
    try {
      const result = await submitStudentSupport({ subject: subject.trim(), category, message: message.trim() });
      setSuccess(result.message); setSubject(''); setMessage(''); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to submit support request.'); }
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><Text style={styles.title}>Student Support</Text></View>
    <ScrollView contentContainerStyle={styles.content}>
      <Text style={styles.section}>Frequently asked questions</Text>
      {faqs.map((faq) => <View key={faq.question} style={styles.card}><Text style={styles.question}>{faq.question}</Text><Text style={styles.answer}>{faq.answer}</Text></View>)}
      <Text style={styles.section}>Submit a request</Text>
      <Text style={styles.label}>Category</Text>
      <View style={styles.categories}>{['technical','placement','application','attendance','academic','other'].map((item) => <Pressable key={item} onPress={() => setCategory(item)} style={[styles.category, category === item && styles.categoryActive]}><Text style={styles.categoryText}>{item}</Text></Pressable>)}</View>
      <Text style={styles.label}>Subject</Text><TextInput value={subject} onChangeText={setSubject} style={styles.input} placeholder="What do you need help with?" placeholderTextColor="#94A3B8" />
      <Text style={styles.label}>Message</Text><TextInput value={message} onChangeText={setMessage} style={[styles.input, styles.textArea]} multiline numberOfLines={5} placeholder="Describe the issue" placeholderTextColor="#94A3B8" />
      {error ? <Text style={styles.error}>{error}</Text> : null}{success ? <Text style={styles.success}>{success}</Text> : null}
      <Pressable onPress={submit} style={styles.submit}><Text style={styles.submitText}>Submit request</Text></Pressable>
      <Text style={styles.section}>My requests</Text>
      {requests.length === 0 ? <Text style={styles.empty}>No support requests submitted.</Text> : null}
      {requests.map((request) => {
        const replies = Array.isArray(request.replies) ? request.replies as SupportReply[] : [];
        return <View key={String(request.request_id)} style={styles.card}>
          <View style={styles.requestTop}><Text style={styles.question}>{String(request.subject)}</Text><Text style={styles.status}>{String(request.status).replace('_',' ')}</Text></View>
          <Text style={styles.answer}>{String(request.message)}</Text>
          {replies.map((reply, index) => <View key={`${String(request.request_id)}-${index}`} style={styles.reply}>
            <Text style={styles.replyBy}>{reply.admin_name || 'Faculty administrator'}</Text>
            <Text style={styles.response}>{reply.reply_body}</Text>
          </View>)}
          {!replies.length && request.admin_response ? <Text style={styles.response}>Response: {String(request.admin_response)}</Text> : null}
        </View>;
      })}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 }, back: { color: colors.accent, fontSize: 32, marginRight: 12 }, title: { color: colors.ink, fontSize: 20, fontWeight: '800' }, content: { padding: 16, paddingBottom: 35 },
  section: { color: colors.ink, fontSize: 16, fontWeight: '800', marginBottom: 10, marginTop: 20 }, card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 8, padding: 13 }, question: { color: colors.ink, flex: 1, fontSize: 12, fontWeight: '800' }, answer: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 5 }, label: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6, marginTop: 10 }, categories: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, category: { borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginBottom: 5, paddingHorizontal: 9, paddingVertical: 7 }, categoryActive: { backgroundColor: '#F3E7D5', borderColor: colors.accent }, categoryText: { color: colors.ink, fontSize: 10, textTransform: 'capitalize' },
  input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, padding: 11 }, textArea: { minHeight: 110, textAlignVertical: 'top' }, error: { color: colors.danger, fontSize: 12, marginTop: 10 }, success: { color: colors.success, fontSize: 12, marginTop: 10 }, submit: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 12, padding: 13 }, submitText: { color: colors.white, fontSize: 12, fontWeight: '800' }, empty: { color: colors.muted, fontSize: 12 }, requestTop: { alignItems: 'center', flexDirection: 'row' }, status: { color: colors.accent, fontSize: 10, fontWeight: '800', textTransform: 'capitalize' }, reply: { backgroundColor: '#F8F4ED', borderLeftColor: colors.accent, borderLeftWidth: 3, marginTop: 10, padding: 9 }, replyBy: { color: colors.ink, fontSize: 10, fontWeight: '800' }, response: { color: colors.ink, fontSize: 11, lineHeight: 17, marginTop: 5 },
});
