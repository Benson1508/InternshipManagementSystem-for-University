// screens/admin/ManageUsersScreen.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, TextInput, FlatList,
  RefreshControl, Alert, TouchableOpacity, SafeAreaView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';
import ListCard from '../../components/admin/ListCard';
import StatusPill from '../../components/admin/StatusPill';
import LoadingView from '../../components/admin/LoadingView';
import EmptyView from '../../components/admin/EmptyView';
import FilterChips from '../../components/admin/FilterChips';

const ROLE_FILTERS = [
  { label: 'All',       value: null },
  { label: 'Students',  value: 'student' },
  { label: 'Employers', value: 'employer' },
  { label: 'Admins',    value: 'admin' },
];

export default function ManageUsersScreen({ navigation }) {
  const [users, setUsers]       = useState([]);
  const [loading, setLoading]   = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [role, setRole]         = useState(null);
  const [query, setQuery]       = useState('');

  const fetchUsers = useCallback(async () => {
    try {
      const params = {};
      if (role) params.role = role;
      if (query.trim()) params.q = query.trim();
      const res = await api.get('/admin/users_list.php', { params });
      if (res.data.success) setUsers(res.data.data);
      else Alert.alert('Error', res.data.message || 'Failed to load users');
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally { setLoading(false); setRefreshing(false); }
  }, [role, query]);

  useEffect(() => { setLoading(true); fetchUsers(); }, [fetchUsers]);

  // Reload when returning from Add/Detail
  useEffect(() => {
    const unsub = navigation.addListener('focus', () => { fetchUsers(); });
    return unsub;
  }, [navigation, fetchUsers]);

  const onRefresh = () => { setRefreshing(true); fetchUsers(); };

  const renderItem = ({ item }) => (
    <ListCard
      icon={item.role === 'admin' ? 'shield-checkmark' : item.role === 'employer' ? 'business' : 'school'}
      iconColor={item.role === 'admin' ? '#D32F2F' : item.role === 'employer' ? '#388E3C' : '#1976D2'}
      title={item.name}
      subtitle={item.email}
      meta={`Role: ${item.role}`}
      right={<StatusPill status={item.status} />}
      onPress={() => navigation.navigate('UserDetail', { id: item.id })}
    />
  );

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title="Manage Users"
        subtitle={`${users.length} ${users.length === 1 ? 'user' : 'users'}`}
        onBack={() => navigation.goBack()}
        rightAction={
          <TouchableOpacity
            style={styles.addBtn}
            onPress={() => navigation.navigate('UserForm', {})}
            hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
          >
            <Ionicons name="add" size={24} color="#fff" />
          </TouchableOpacity>
        }
      />

      <View style={styles.searchWrap}>
        <Ionicons name="search" size={18} color="#888" />
        <TextInput
          style={styles.searchInput}
          placeholder="Search by name or email..."
          placeholderTextColor="#999"
          value={query}
          onChangeText={setQuery}
          returnKeyType="search"
          onSubmitEditing={fetchUsers}
        />
        {query.length > 0 && (
          <TouchableOpacity onPress={() => setQuery('')}>
            <Ionicons name="close-circle" size={18} color="#bbb" />
          </TouchableOpacity>
        )}
      </View>

      <FilterChips options={ROLE_FILTERS} value={role} onChange={setRole} />

      {loading ? (
        <LoadingView message="Loading users..." />
      ) : (
        <FlatList
          data={users}
          keyExtractor={(item) => String(item.id)}
          renderItem={renderItem}
          contentContainerStyle={styles.list}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={<EmptyView icon="people-outline" title="No users found" subtitle="Tap + to add one." />}
        />
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f5f5' },
  addBtn: {
    width: 40, height: 40, borderRadius: 20,
    alignItems: 'center', justifyContent: 'center',
    backgroundColor: 'rgba(255,255,255,0.25)',
  },
  searchWrap: {
    flexDirection: 'row', alignItems: 'center',
    backgroundColor: '#fff', marginHorizontal: 16, marginTop: 12,
    borderRadius: 10, paddingHorizontal: 12, height: 44,
    borderWidth: 1, borderColor: '#eee',
  },
  searchInput: { flex: 1, marginLeft: 8, fontSize: 14, color: '#222' },
  list: { padding: 16, paddingTop: 4 },
});