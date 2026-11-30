// screens/admin/ManageEmployersScreen.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, RefreshControl,
  Alert, SafeAreaView, Linking, TouchableOpacity,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';
import LoadingView from '../../components/admin/LoadingView';
import EmptyView from '../../components/admin/EmptyView';
import StatusPill from '../../components/admin/StatusPill';

export default function ManageEmployersScreen({ navigation }) {
  const [employers, setEmployers] = useState([]);
  const [loading, setLoading]     = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const fetchEmployers = useCallback(async () => {
    try {
      const res = await api.get('/admin/employers_list.php');
      if (res.data.success) setEmployers(res.data.data);
      else Alert.alert('Error', res.data.message);
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { fetchEmployers(); }, [fetchEmployers]);

  const onRefresh = () => { setRefreshing(true); fetchEmployers(); };

  const callPhone = (phone) => {
    if (!phone) return;
    Linking.openURL(`tel:${phone}`).catch(() => Alert.alert('Error', 'Cannot open dialer'));
  };

  const sendEmail = (email) => {
    if (!email) return;
    Linking.openURL(`mailto:${email}`).catch(() => Alert.alert('Error', 'Cannot open mail app'));
  };

  const renderItem = ({ item }) => (
    <View style={styles.card}>
      <View style={styles.cardHeader}>
        <View style={styles.iconCircle}>
          <Ionicons name="business" size={22} color="#388E3C" />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={styles.company} numberOfLines={1}>{item.companyName}</Text>
          <Text style={styles.industry} numberOfLines={1}>{item.industry}</Text>
        </View>
        <StatusPill status={item.status} />
      </View>

      <View style={styles.divider} />

      <View style={styles.row}>
        <Ionicons name="person-outline" size={16} color="#666" />
        <Text style={styles.rowText}>{item.contactName}</Text>
      </View>

      <TouchableOpacity style={styles.row} onPress={() => sendEmail(item.contactEmail)}>
        <Ionicons name="mail-outline" size={16} color="#1976D2" />
        <Text style={[styles.rowText, { color: '#1976D2' }]}>{item.contactEmail}</Text>
      </TouchableOpacity>

      <TouchableOpacity style={styles.row} onPress={() => callPhone(item.contactPhone)}>
        <Ionicons name="call-outline" size={16} color="#1976D2" />
        <Text style={[styles.rowText, { color: '#1976D2' }]}>{item.contactPhone}</Text>
      </TouchableOpacity>

      {item.website ? (
        <View style={styles.row}>
          <Ionicons name="globe-outline" size={16} color="#666" />
          <Text style={styles.rowText} numberOfLines={1}>{item.website}</Text>
        </View>
      ) : null}
    </View>
  );

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title="Manage Employers"
        subtitle={`${employers.length} registered`}
        onBack={() => navigation.goBack()}
      />
      {loading ? (
        <LoadingView message="Loading employers..." />
      ) : (
        <FlatList
          data={employers}
          keyExtractor={(item) => String(item.id)}
          renderItem={renderItem}
          contentContainerStyle={styles.list}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={<EmptyView icon="business-outline" title="No employers yet" />}
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f5f5' },
  list: { padding: 16 },
  card: {
    backgroundColor: '#fff', borderRadius: 12, padding: 16,
    marginBottom: 12, borderWidth: 1, borderColor: '#eee',
  },
  cardHeader: { flexDirection: 'row', alignItems: 'center' },
  iconCircle: {
    width: 44, height: 44, borderRadius: 22, backgroundColor: '#E8F5E9',
    alignItems: 'center', justifyContent: 'center', marginRight: 12,
  },
  company: { fontSize: 16, fontWeight: '700', color: '#222' },
  industry: { fontSize: 13, color: '#666', marginTop: 2 },
  divider: { height: 1, backgroundColor: '#f0f0f0', marginVertical: 12 },
  row: { flexDirection: 'row', alignItems: 'center', paddingVertical: 4, gap: 8 },
  rowText: { fontSize: 13, color: '#555', flex: 1 },
});