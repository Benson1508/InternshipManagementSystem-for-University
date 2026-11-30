import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import { deleteAllNotifications, deleteNotification, getNotifications, markNotificationsRead } from '../lib/api';

type NotificationItem = Record<string, string | number | null>;
const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#C4884B', line: '#E3E9F0', danger: '#B42318' };

export default function SupervisorNotificationsScreen() {
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [filter, setFilter] = useState<'all' | 'unread'>('all');
  const [unreadCount, setUnreadCount] = useState(0);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const load = () => {
    setError('');
    return getNotifications(filter)
      .then((response) => { setNotifications(response.notifications); setUnreadCount(response.unread_count); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load notifications.'));
  };
  useEffect(() => { load(); }, [filter]);

  const markAllRead = async () => {
    setBusy(true);
    try { await markNotificationsRead(); await load(); }
    catch (requestError) { setError(requestError instanceof Error ? requestError.message : 'Could not update notifications.'); }
    finally { setBusy(false); }
  };
  const removeOne = (item: NotificationItem) => {
    Alert.alert('Delete notification?', 'This notification will be removed from your inbox.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: async () => {
        setBusy(true);
        try { await deleteNotification(Number(item.notification_id)); await load(); }
        catch (requestError) { setError(requestError instanceof Error ? requestError.message : 'Could not delete notification.'); }
        finally { setBusy(false); }
      } },
    ]);
  };
  const removeAll = () => {
    Alert.alert('Delete all notifications?', 'This will permanently clear your notification inbox.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete all', style: 'destructive', onPress: async () => {
        setBusy(true);
        try { await deleteAllNotifications(); await load(); }
        catch (requestError) { setError(requestError instanceof Error ? requestError.message : 'Could not delete notifications.'); }
        finally { setBusy(false); }
      } },
    ]);
  };
  const openNotification = async (item: NotificationItem) => {
    if (Number(item.is_read) === 0) {
      try { await markNotificationsRead(Number(item.notification_id)); await load(); }
      catch (requestError) { setError(requestError instanceof Error ? requestError.message : 'Could not mark notification as read.'); return; }
    }
    const target = String(item.link || '');
    if (/\/supervisor\/confirm_supervision\.php/.test(target)) {
      const id = target.match(/[?&]period_id=(\d+)/)?.[1];
      if (id) router.push({ pathname: '/supervisor-confirm', params: { periodId: id } });
    } else if (/\/supervisor\/my_students\.php/.test(target)) router.push('/supervisor-students');
    else if (/\/supervisor\/profile\.php/.test(target)) router.push('/supervisor-profile');
    else if (/\/supervisor\/dashboard\.php/.test(target)) router.push('/supervisor-dashboard');
  };

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}>
      <Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable>
      <View style={styles.heading}><Text style={styles.kicker}>SUPERVISOR</Text><Text style={styles.title}>Notifications</Text></View>
      <Pressable disabled={busy || unreadCount === 0} onPress={markAllRead}><Text style={[styles.headerAction, (!unreadCount || busy) && styles.disabled]}>{busy ? '...' : 'Mark all read'}</Text></Pressable>
    </View>
    <View style={styles.toolbar}>
      <View style={styles.filters}>
        <Pressable onPress={() => setFilter('all')} style={[styles.filter, filter === 'all' && styles.filterActive]}><Text style={[styles.filterText, filter === 'all' && styles.filterActiveText]}>All</Text></Pressable>
        <Pressable onPress={() => setFilter('unread')} style={[styles.filter, filter === 'unread' && styles.filterActive]}><Text style={[styles.filterText, filter === 'unread' && styles.filterActiveText]}>Unread · {unreadCount}</Text></Pressable>
      </View>
      <Pressable disabled={busy || notifications.length === 0} onPress={removeAll}><Text style={[styles.deleteAll, (busy || notifications.length === 0) && styles.disabled]}>Clear all</Text></Pressable>
    </View>
    <ScrollView contentContainerStyle={styles.content}>
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {!error && notifications.length === 0 ? <Text style={styles.empty}>You have no {filter === 'unread' ? 'unread ' : ''}notifications.</Text> : null}
      {notifications.map((item) => <View key={String(item.notification_id)} style={[styles.item, Number(item.is_read) === 0 && styles.unread]}>
        <Pressable accessibilityRole={item.link ? 'button' : undefined} onPress={() => openNotification(item)} style={styles.itemCopy}>
          <View style={styles.messageRow}>{Number(item.is_read) === 0 ? <View style={styles.dot} /> : null}<Text style={styles.message}>{String(item.message || '')}</Text></View>
          <Text style={styles.date}>{String(item.created_at || '')}</Text>
          {item.link ? <Text style={styles.openLink}>Open notification ›</Text> : null}
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel="Delete notification" disabled={busy} onPress={() => removeOne(item)} style={styles.remove}><Text style={styles.removeText}>Delete</Text></Pressable>
      </View>)}
    </ScrollView>
  </SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 14 },
  back: { color: colors.accent, fontSize: 30, marginRight: 12 },
  heading: { flex: 1 },
  kicker: { color: colors.accent, fontSize: 9, fontWeight: '800', letterSpacing: 1.3 },
  title: { color: colors.ink, fontSize: 18, fontWeight: '800', marginTop: 3 },
  headerAction: { color: colors.accent, fontSize: 10, fontWeight: '800' },
  toolbar: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 15, paddingTop: 12 },
  filters: { flexDirection: 'row', gap: 7 },
  filter: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 7 },
  filterActive: { backgroundColor: colors.accent, borderColor: colors.accent },
  filterText: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  filterActiveText: { color: colors.white },
  deleteAll: { color: colors.danger, fontSize: 10, fontWeight: '700' },
  disabled: { opacity: 0.45 },
  content: { padding: 15 },
  error: { color: colors.danger, fontSize: 12 },
  empty: { color: colors.muted, fontSize: 12, paddingVertical: 20 },
  item: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', padding: 12 },
  unread: { backgroundColor: '#FFFCF6' },
  itemCopy: { flex: 1 },
  messageRow: { alignItems: 'flex-start', flexDirection: 'row', gap: 7 },
  dot: { backgroundColor: colors.accent, borderRadius: 4, height: 7, marginTop: 5, width: 7 },
  message: { color: colors.ink, flex: 1, fontSize: 11, lineHeight: 17 },
  date: { color: colors.muted, fontSize: 9, marginTop: 5 },
  openLink: { color: colors.accent, fontSize: 9, fontWeight: '700', marginTop: 6 },
  remove: { alignItems: 'center', borderColor: colors.line, borderRadius: 6, borderWidth: 1, justifyContent: 'center', marginLeft: 8, minHeight: 36, paddingHorizontal: 9 },
  removeText: { color: colors.danger, fontSize: 10, fontWeight: '700' },
});
