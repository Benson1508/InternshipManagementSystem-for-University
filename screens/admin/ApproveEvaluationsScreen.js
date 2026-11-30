// screens/admin/ApproveEvaluationsScreen.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, RefreshControl,
  Alert, SafeAreaView, TouchableOpacity,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';
import LoadingView from '../../components/admin/LoadingView';
import EmptyView from '../../components/admin/EmptyView';
import StatusPill from '../../components/admin/StatusPill';
import FilterChips from '../../components/admin/FilterChips';

const FILTERS = [
  { label: 'Pending',  value: 'pending' },
  { label: 'Approved', value: 'approved' },
  { label: 'Rejected', value: 'rejected' },
  { label: 'All',      value: null },
];

export default function ApproveEvaluationsScreen({ navigation }) {
  const [items, setItems]         = useState([]);
  const [loading, setLoading]     = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [status, setStatus]       = useState('pending');

  const fetchData = useCallback(async () => {
    try {
      const params = {};
      if (status) params.status = status;
      const res = await api.get('/admin/evaluations_list.php', { params });
      if (res.data.success) setItems(res.data.data);
      else Alert.alert('Error', res.data.message);
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [status]);

  useEffect(() => { setLoading(true); fetchData(); }, [fetchData]);

  const onRefresh = () => { setRefreshing(true); fetchData(); };

  const act = (evaluation, action) => {
    const verb = action === 'approve' ? 'approve' : 'reject';
    Alert.alert(
      'Confirm',
      `Do you want to ${verb} this evaluation?`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: verb.charAt(0).toUpperCase() + verb.slice(1),
          style: action === 'reject' ? 'destructive' : 'default',
          onPress: async () => {
            try {
              const res = await api.post('/admin/evaluation_action.php', {
                evaluation_id: evaluation.id,
                action,
              });
              if (res.data.success) fetchData();
              else Alert.alert('Error', res.data.message);
            } catch (err) {
              Alert.alert('Error', 'Network error');
            }
          },
        },
      ]
    );
  };

  const renderItem = ({ item }) => (
    <View style={styles.card}>
      <View style={styles.cardTop}>
        <Text style={styles.title} numberOfLines={1}>{item.internshipTitle}</Text>
        <StatusPill status={item.status} />
      </View>

      <Text style={styles.meta} numberOfLines={1}>
        {item.studentName} ({item.studentNumber}) • {item.companyName}
      </Text>

      <View style={styles.divider} />

      <View style={styles.scoreRow}>
        <View style={styles.scoreCircle}>
          <Text style={styles.scoreValue}>{item.score.toFixed(1)}</Text>
          <Text style={styles.scoreLabel}>score</Text>
        </View>
        <View style={{ flex: 1, marginLeft: 12 }}>
          <Text style={styles.comment} numberOfLines={3}>{item.comments}</Text>
        </View>
      </View>

      <View style={styles.row}>
        <Ionicons name="person-outline" size={14} color="#666" />
        <Text style={styles.rowText}>Supervisor: {item.supervisor}</Text>
      </View>
      <View style={styles.row}>
        <Ionicons name="calendar-outline" size={14} color="#666" />
        <Text style={styles.rowText}>Submitted: {item.submittedAt}</Text>
      </View>

      {item.status === 'pending' && (
        <View style={styles.actions}>
          <TouchableOpacity
            style={[styles.actionBtn, styles.rejectBtn]}
            onPress={() => act(item, 'reject')}
          >
            <Ionicons name="close" size={16} color="#fff" />
            <Text style={styles.actionText}>Reject</Text>
          </TouchableOpacity>
          <TouchableOpacity
            style={[styles.actionBtn, styles.approveBtn]}
            onPress={() => act(item, 'approve')}
          >
            <Ionicons name="checkmark" size={16} color="#fff" />
            <Text style={styles.actionText}>Approve</Text>
          </TouchableOpacity>
        </View>
      )}
    </View>
  );

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title="Evaluations"
        subtitle={`${items.length} ${items.length === 1 ? 'result' : 'results'}`}
        onBack={() => navigation.goBack()}
      />
      <FilterChips options={FILTERS} value={status} onChange={setStatus} />
      {loading ? (
        <LoadingView message="Loading evaluations..." />
      ) : (
        <FlatList
          data={items}
          keyExtractor={(item) => String(item.id)}
          renderItem={renderItem}
          contentContainerStyle={styles.list}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={
            <EmptyView
              icon="document-text-outline"
              title="No evaluations"
              subtitle="Nothing matches the current filter."
            />
          }
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f5f5' },
  list: { padding: 16, paddingTop: 4 },
  card: {
    backgroundColor: '#fff', borderRadius: 12, padding: 16,
    marginBottom: 12, borderWidth: 1, borderColor: '#eee',
  },
  cardTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4, gap: 8 },
  title: { fontSize: 15, fontWeight: '700', color: '#222', flex: 1 },
  meta: { fontSize: 12, color: '#666' },
  divider: { height: 1, backgroundColor: '#f0f0f0', marginVertical: 12 },
  scoreRow: { flexDirection: 'row', alignItems: 'center', marginBottom: 12 },
  scoreCircle: {
    width: 56, height: 56, borderRadius: 28,
    backgroundColor: '#FFF3E0', alignItems: 'center', justifyContent: 'center',
  },
  scoreValue: { fontSize: 18, fontWeight: '800', color: '#E65100' },
  scoreLabel: { fontSize: 10, color: '#E65100', marginTop: -2 },
  comment: { fontSize: 13, color: '#444', fontStyle: 'italic' },
  row: { flexDirection: 'row', alignItems: 'center', paddingVertical: 2, gap: 8 },
  rowText: { fontSize: 12, color: '#666', flex: 1 },
  actions: { flexDirection: 'row', gap: 10, marginTop: 14 },
  actionBtn: {
    flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center',
    paddingVertical: 12, borderRadius: 10, gap: 6,
  },
  rejectBtn:  { backgroundColor: '#D32F2F' },
  approveBtn: { backgroundColor: '#388E3C' },
  actionText: { color: '#fff', fontWeight: '700', fontSize: 14 },
});