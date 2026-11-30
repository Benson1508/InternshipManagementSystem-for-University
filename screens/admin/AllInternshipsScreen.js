// screens/admin/AllInternshipsScreen.js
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
import StatusPill from '../../components/admin/StatusPill';
import FilterChips from '../../components/admin/FilterChips';

const FILTERS = [
  { label: 'All',         value: null },
  { label: 'Pending',     value: 'pending' },
  { label: 'In Progress', value: 'in_progress' },
  { label: 'Completed',   value: 'completed' },
];

export default function AllInternshipsScreen({ navigation }) {
  const [items, setItems]         = useState([]);
  const [loading, setLoading]     = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [status, setStatus]       = useState(null);

  const fetchData = useCallback(async () => {
    try {
      const res = await api.get('/admin/internships_list.php');
      if (res.data.success) {
        const filtered = status ? res.data.data.filter(i => i.status === status) : res.data.data;
        setItems(filtered);
      } else {
        Alert.alert('Error', res.data.message);
      }
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [status]);

  useEffect(() => { setLoading(true); fetchData(); }, [fetchData]);

  const onRefresh = () => { setRefreshing(true); fetchData(); };

  const renderItem = ({ item }) => (
    <View style={styles.card}>
      <View style={styles.cardTop}>
        <Text style={styles.title} numberOfLines={1}>{item.title}</Text>
        <StatusPill status={item.status} />
      </View>
      <Text style={styles.company} numberOfLines={1}>{item.companyName}</Text>
      <View style={styles.divider} />

      <View style={styles.row}>
        <Ionicons name="person-outline" size={15} color="#666" />
        <Text style={styles.rowText}>
          {item.studentName} ({item.studentNumber})
        </Text>
      </View>
      <View style={styles.row}>
        <Ionicons name="calendar-outline" size={15} color="#666" />
        <Text style={styles.rowText}>
          {item.startDate} → {item.endDate}
        </Text>
      </View>
      <View style={styles.row}>
        <Ionicons name="location-outline" size={15} color="#666" />
        <Text style={styles.rowText} numberOfLines={1}>{item.location}</Text>
      </View>
      <View style={styles.row}>
        <Ionicons name="school-outline" size={15} color="#666" />
        <Text style={styles.rowText} numberOfLines={1}>Supervisor: {item.supervisor}</Text>
      </View>
    </View>
  );

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title="All Internships"
        subtitle={`${items.length} ${items.length === 1 ? 'record' : 'records'}`}
        onBack={() => navigation.goBack()}
      />
      <FilterChips options={FILTERS} value={status} onChange={setStatus} />
      {loading ? (
        <LoadingView message="Loading internships..." />
      ) : (
        <FlatList
          data={items}
          keyExtractor={(item) => String(item.id)}
          renderItem={renderItem}
          contentContainerStyle={styles.list}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={
            <EmptyView
              icon="briefcase-outline"
              title="No internships found"
              subtitle="Internships will appear here once students are placed."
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
  title: { fontSize: 16, fontWeight: '700', color: '#222', flex: 1 },
  company: { fontSize: 13, color: '#666', marginBottom: 10 },
  divider: { height: 1, backgroundColor: '#f0f0f0', marginBottom: 10 },
  row: { flexDirection: 'row', alignItems: 'center', paddingVertical: 3, gap: 8 },
  rowText: { fontSize: 13, color: '#555', flex: 1 },
});