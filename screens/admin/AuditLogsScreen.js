// screens/admin/AuditLogsScreen.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, RefreshControl,
  Alert, SafeAreaView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';
import LoadingView from '../../components/admin/LoadingView';
import EmptyView from '../../components/admin/EmptyView';

const ACTION_ICONS = {
  user_login:                    { icon: 'log-in-outline',          color: '#1976D2' },
  user_logout:                   { icon: 'log-out-outline',         color: '#666' },
  user_status_changed:           { icon: 'shield-outline',          color: '#D32F2F' },
  password_reset_requested:      { icon: 'key-outline',             color: '#F57C00' },
  password_reset_completed:      { icon: 'lock-closed-outline',     color: '#388E3C' },
  changed_password_forced:       { icon: 'lock-closed-outline',     color: '#F57C00' },
  evaluation_approved:           { icon: 'checkmark-circle-outline',color: '#388E3C' },
  evaluation_rejected:           { icon: 'close-circle-outline',    color: '#D32F2F' },
};

function fmtDate(s) {
  if (!s) return '';
  // s is like '2026-09-18 09:23:56'
  const [date, time] = s.split(' ');
  return `${date} • ${time?.slice(0, 5) || ''}`;
}

export default function AuditLogsScreen({ navigation }) {
  const [logs, setLogs]           = useState([]);
  const [loading, setLoading]     = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [meta, setMeta]           = useState({ total: 0 });

  const fetchData = useCallback(async () => {
    try {
      const res = await api.get('/admin/audit_logs.php', { params: { limit: 100 } });
      if (res.data.success) {
        setLogs(res.data.data);
        setMeta(res.data.meta || { total: res.data.data.length });
      } else {
        Alert.alert('Error', res.data.message);
      }
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { fetchData(); }, [fetchData]);

  const onRefresh = () => { setRefreshing(true); fetchData(); };

  const renderItem = ({ item }) => {
    const cfg = ACTION_ICONS[item.action] || { icon: 'ellipse-outline', color: '#888' };
    return (
      <View style={styles.row}>
        <View style={[styles.iconWrap, { backgroundColor: cfg.color + '18' }]}>
          <Ionicons name={cfg.icon} size={18} color={cfg.color} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={styles.action}>{item.action.replace(/_/g, ' ')}</Text>
          <Text style={styles.details} numberOfLines={2}>{item.details || '—'}</Text>
          <Text style={styles.actor}>{item.actor}</Text>
        </View>
        <Text style={styles.time}>{fmtDate(item.createdAt)}</Text>
      </View>
    );
  };

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title="Audit Logs"
        subtitle={`Showing latest ${logs.length} of ${meta.total}`}
        onBack={() => navigation.goBack()}
      />
      {loading ? (
        <LoadingView message="Loading logs..." />
      ) : (
        <FlatList
          data={logs}
          keyExtractor={(item) => String(item.id)}
          renderItem={renderItem}
          contentContainerStyle={styles.list}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={<EmptyView icon="document-outline" title="No activity yet" />}
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f5f5' },
  list: { padding: 16 },
  row: {
    flexDirection: 'row', alignItems: 'flex-start',
    backgroundColor: '#fff', borderRadius: 10, padding: 12,
    marginBottom: 8, borderWidth: 1, borderColor: '#eee',
  },
  iconWrap: {
    width: 36, height: 36, borderRadius: 18,
    alignItems: 'center', justifyContent: 'center', marginRight: 10,
  },
  action: { fontSize: 13, fontWeight: '700', color: '#222', textTransform: 'capitalize' },
  details: { fontSize: 12, color: '#555', marginTop: 2 },
  actor: { fontSize: 11, color: '#888', marginTop: 4 },
  time: { fontSize: 11, color: '#888', marginLeft: 8 },
});