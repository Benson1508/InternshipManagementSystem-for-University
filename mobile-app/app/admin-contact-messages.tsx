import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { AdminContactMessage, AdminContactReply, getAdminContactMessages, replyToAdminContactMessage } from '../lib/api';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', danger: '#D08770', success: '#4B816A' };

export default function AdminContactMessagesScreen() {
  const [messages, setMessages] = useState<AdminContactMessage[]>([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [selected, setSelected] = useState<AdminContactMessage | null>(null);
  const [replies, setReplies] = useState<AdminContactReply[]>([]);
  const [reply, setReply] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const load = async (id?: number) => {
    setLoading(true);
    setError('');
    try {
      const response = await getAdminContactMessages(id);
      setMessages(response.messages);
      setUnreadCount(response.unread_count);
      setSelected(response.selected_message);
      setReplies(response.replies);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to load contact messages.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { void load(); }, []);

  const selectMessage = (item: AdminContactMessage) => {
    setNotice('');
    setReply('');
    void load(item.contact_message_id);
  };

  const sendReply = async () => {
    if (!selected || !reply.trim() || reply.length > 10000) {
      setError('Enter a reply of no more than 10,000 characters.');
      return;
    }
    setSaving(true);
    setError('');
    setNotice('');
    try {
      const result = await replyToAdminContactMessage({ action: 'reply', contact_message_id: selected.contact_message_id, reply });
      setNotice(result.message);
      setReply('');
      await load(selected.contact_message_id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to send the reply.');
    } finally {
      setSaving(false);
    }
  };

  const retryReply = async (replyId: number) => {
    if (!selected) return;
    setSaving(true);
    setError('');
    setNotice('');
    try {
      const result = await replyToAdminContactMessage({ action: 'retry_reply', contact_message_id: selected.contact_message_id, reply_id: replyId });
      setNotice(result.message);
      await load(selected.contact_message_id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to retry the reply.');
    } finally {
      setSaving(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹ Admin dashboard</Text></Pressable>
        <Text style={styles.kicker}>ADMIN WORKSPACE</Text>
        <Text style={styles.title}>Contact Us inbox</Text>
        <Text style={styles.subtitle}>{unreadCount} unread message{unreadCount === 1 ? '' : 's'}</Text>
        {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
        {notice ? <Text accessibilityRole="alert" style={styles.notice}>{notice}</Text> : null}
        {loading ? <Text style={styles.empty}>Loading contact messages...</Text> : selected ? <>
          <Pressable accessibilityRole="button" onPress={() => { setNotice(''); void load(); }} style={styles.backToList}><Text style={styles.backText}>‹ All messages</Text></Pressable>
          <View style={styles.card}>
            <Text style={styles.email}>{selected.sender_email}</Text>
            <Text style={styles.date}>{selected.created_at}</Text>
            <Text style={styles.body}>{selected.message}</Text>
          </View>
          <Text style={styles.sectionTitle}>Replies</Text>
          {replies.length ? replies.map((item) => <View key={item.contact_reply_id} style={styles.replyCard}>
            <Text style={styles.email}>{item.admin_email || 'Administrator'} · {item.email_status}</Text>
            <Text style={styles.date}>{item.created_at}</Text>
            <Text style={styles.body}>{item.reply_body}</Text>
            {item.email_status === 'failed' ? <Pressable accessibilityRole="button" disabled={saving} onPress={() => void retryReply(item.contact_reply_id)} style={styles.retry}><Text style={styles.retryText}>{saving ? 'Retrying...' : 'Retry email'}</Text></Pressable> : null}
          </View>) : <Text style={styles.empty}>No replies yet.</Text>}
          <View style={styles.card}>
            <Text style={styles.sectionTitle}>Reply to sender</Text>
            <TextInput value={reply} onChangeText={setReply} multiline maxLength={10000} placeholder="Write a reply" placeholderTextColor="#94A3B8" style={styles.input} />
            <Text style={styles.counter}>{reply.length} / 10,000</Text>
            <Pressable accessibilityRole="button" disabled={saving} onPress={() => void sendReply()} style={[styles.sendButton, saving && styles.disabled]}><Text style={styles.sendText}>{saving ? 'Sending...' : 'Send reply'}</Text></Pressable>
          </View>
        </> : messages.length ? messages.map((item) => <Pressable key={item.contact_message_id} accessibilityRole="button" onPress={() => selectMessage(item)} style={styles.messageRow}>
          <View style={styles.messageCopy}>
            <Text style={styles.email}>{item.sender_email} {Number(item.is_read) ? '' : '· Unread'}</Text>
            <Text style={styles.preview} numberOfLines={2}>{item.message}</Text>
            <Text style={styles.date}>{item.created_at}{Number(item.has_sent_reply) ? ' · Replied' : ''}</Text>
          </View>
          <Text style={styles.chevron}>›</Text>
        </Pressable>) : <Text style={styles.empty}>No contact messages found.</Text>}
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  flex: { flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { alignSelf: 'flex-start', paddingVertical: 6 },
  backText: { color: colors.accent, fontSize: 12, fontWeight: '700' },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2, marginTop: 16 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 5 },
  subtitle: { color: colors.muted, fontSize: 12, marginTop: 6 },
  error: { color: colors.danger, fontSize: 12, marginTop: 12 },
  notice: { backgroundColor: '#E7F2EB', borderRadius: 6, color: colors.success, fontSize: 12, lineHeight: 18, marginTop: 12, padding: 10 },
  backToList: { alignSelf: 'flex-start', marginTop: 16, paddingVertical: 8 },
  card: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 14, padding: 14 },
  messageRow: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 13 },
  messageCopy: { flex: 1 },
  email: { color: colors.ink, fontSize: 13, fontWeight: '800' },
  preview: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 5 },
  date: { color: colors.muted, fontSize: 10, marginTop: 5 },
  body: { color: colors.ink, fontSize: 13, lineHeight: 20, marginTop: 12 },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800', marginTop: 18 },
  replyCard: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 10, padding: 13 },
  retry: { alignSelf: 'flex-start', backgroundColor: colors.light, borderRadius: 6, marginTop: 10, paddingHorizontal: 10, paddingVertical: 8 },
  retryText: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  input: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, minHeight: 120, padding: 10, textAlignVertical: 'top' },
  counter: { color: colors.muted, fontSize: 10, marginTop: 5, textAlign: 'right' },
  sendButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 6, marginTop: 10, padding: 11 },
  sendText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  disabled: { opacity: 0.5 },
  empty: { color: colors.muted, fontSize: 12, paddingVertical: 18 },
  chevron: { color: colors.muted, fontSize: 23, paddingLeft: 8 },
});
