// screens/admin/UserDetailScreen.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  SafeAreaView, Alert, ActivityIndicator,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';
import StatusPill from '../../components/admin/StatusPill';

const ROLE_COLOR = { admin: '#D32F2F', student: '#1976D2', employer: '#388E3C' };

export default function UserDetailScreen({ navigation, route }) {
  const userId = route.params?.id;
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    try {
      const res = await api.get('/admin/user_get.php', { params: { id: userId } });
      if (res.data.success) setUser(res.data.data);
      else Alert.alert('Error', res.data.message);
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally { setLoading(false); }
  }, [userId]);

  useEffect(() => { load(); }, [load]);

  // Re-load when returning from Edit
  useEffect(() => {
    const unsub = navigation.addListener('focus', () => { load(); });
    return unsub;
  }, [navigation, load]);

  const toggleStatus = () => {
    const next = user.status === 'active' ? 'disable' : 'enable';
    Alert.alert('Confirm', `Do you want to ${next} this user?`, [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Yes',
        onPress: async () => {
          try {
            const res = await api.post('/admin/user_toggle.php', { user_id: user.id });
            if (res.data.success) load();
          } catch { Alert.alert('Error', 'Network error'); }
        },
      },
    ]);
  };

  const deleteUser = () => {
    Alert.alert(
      'Delete User',
      'This will deactivate the account. Continue?',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Delete', style: 'destructive',
          onPress: async () => {
            try {
              const res = await api.post('/admin/user_delete.php', { user_id: user.id });
              if (res.data.success) {
                Alert.alert('Deleted', 'User removed.', [
                  { text: 'OK', onPress: () => navigation.goBack() },
                ]);
              } else Alert.alert('Error', res.data.message);
            } catch { Alert.alert('Error', 'Network error'); }
          },
        },
      ]
    );
  };

  if (loading) {
    return (
      <SafeAreaView style={styles.container}>
        <AdminHeader title="User Details" onBack={() => navigation.goBack()} />
        <View style={styles.center}><ActivityIndicator size="large" color="#D32F2F" /></View>
      </SafeAreaView>
    );
  }
  if (!user) return null;

  const color = ROLE_COLOR[user.role] || '#D32F2F';
  const p = user.profile || {};

  const Row = ({ icon, label, value }) => value ? (
    <View style={styles.row}>
      <Ionicons name={icon} size={16} color="#666" />
      <Text style={styles.rowLabel}>{label}</Text>
      <Text style={styles.rowValue} numberOfLines={2}>{value}</Text>
    </View>
  ) : null;

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title={user.role === 'admin' ? 'Administrator' : user.role === 'student' ? 'Student' : 'Employer'}
        subtitle={user.email}
        onBack={() => navigation.goBack()}
      />
      <ScrollView contentContainerStyle={styles.scroll}>

        {/* Header card */}
        <View style={[styles.hero, { backgroundColor: color }]}>
          <View style={styles.avatar}>
            <Ionicons
              name={user.role === 'admin' ? 'shield-checkmark' : user.role === 'student' ? 'school' : 'business'}
              size={28} color={color}
            />
          </View>
          <Text style={styles.heroName}>{p.fullName || p.companyName || 'Administrator'}</Text>
          <Text style={styles.heroRole}>{user.role.toUpperCase()}</Text>
          <View style={{ marginTop: 10 }}><StatusPill status={user.status} /></View>
        </View>

        {/* Account */}
        <Text style={styles.sectionTitle}>Account</Text>
        <View style={styles.card}>
          <Row icon="mail-outline" label="Email" value={user.email} />
          <Row icon="time-outline" label="Created" value={user.createdAt} />
          {user.role === 'admin' && <Row icon="shield-outline" label="Scope" value={user.adminScope} />}
        </View>

        {/* Student profile */}
        {user.role === 'student' && (
          <>
            <Text style={styles.sectionTitle}>Student Details</Text>
            <View style={styles.card}>
              <Row icon="person-outline" label="Full Name" value={p.fullName} />
              <Row icon="id-card-outline" label="Student No" value={p.studentNumber} />
              <Row icon="document-text-outline" label="Reg No" value={p.registrationNumber} />
              <Row icon="book-outline" label="Course" value={p.course} />
              <Row icon="call-outline" label="Phone" value={p.phone} />
            </View>
          </>
        )}

        {/* Employer profile */}
        {user.role === 'employer' && (
          <>
            <Text style={styles.sectionTitle}>Company Details</Text>
            <View style={styles.card}>
              <Row icon="business-outline" label="Company" value={p.companyName} />
              <Row icon="pricetag-outline" label="Industry" value={p.industry} />
              <Row icon="person-outline" label="Contact" value={p.contactName} />
              <Row icon="mail-outline" label="Email" value={p.contactEmail} />
              <Row icon="call-outline" label="Phone" value={p.contactPhone} />
              <Row icon="globe-outline" label="Website" value={p.website} />
              <Row icon="location-outline" label="Address" value={p.address} />
            </View>
          </>
        )}

        {/* Actions */}
        <Text style={styles.sectionTitle}>Actions</Text>

        <TouchableOpacity
          style={[styles.action, { borderColor: color }]}
          onPress={() => navigation.navigate('UserForm', { id: user.id })}
        >
          <Ionicons name="create-outline" size={20} color={color} />
          <Text style={[styles.actionText, { color }]}>Edit User</Text>
          <Ionicons name="chevron-forward" size={18} color={color} />
        </TouchableOpacity>

        <TouchableOpacity
          style={[styles.action, { borderColor: '#F57C00' }]}
          onPress={toggleStatus}
        >
          <Ionicons name={user.status === 'active' ? 'pause-circle-outline' : 'play-circle-outline'} size={20} color="#F57C00" />
          <Text style={[styles.actionText, { color: '#F57C00' }]}>
            {user.status === 'active' ? 'Disable Account' : 'Enable Account'}
          </Text>
          <Ionicons name="chevron-forward" size={18} color="#F57C00" />
        </TouchableOpacity>

        <TouchableOpacity
          style={[styles.action, { borderColor: '#D32F2F' }]}
          onPress={deleteUser}
        >
          <Ionicons name="trash-outline" size={20} color="#D32F2F" />
          <Text style={[styles.actionText, { color: '#D32F2F' }]}>Delete User</Text>
          <Ionicons name="chevron-forward" size={18} color="#D32F2F" />
        </TouchableOpacity>

        <View style={{ height: 40 }} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#F5F7FA' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  scroll: { padding: 16 },
  hero: {
    borderRadius: 16, padding: 20, alignItems: 'center', marginBottom: 20,
  },
  avatar: {
    width: 64, height: 64, borderRadius: 32, backgroundColor: '#fff',
    alignItems: 'center', justifyContent: 'center', marginBottom: 10,
  },
  heroName: { color: '#fff', fontSize: 20, fontWeight: '800' },
  heroRole: { color: '#fff', fontSize: 12, fontWeight: '700', letterSpacing: 1.2, marginTop: 4, opacity: 0.9 },
  sectionTitle: {
    fontSize: 12, fontWeight: '800', color: '#888', textTransform: 'uppercase',
    letterSpacing: 0.6, marginBottom: 8, marginTop: 8, marginLeft: 4,
  },
  card: {
    backgroundColor: '#fff', borderRadius: 12, padding: 14, marginBottom: 8,
    borderWidth: 1, borderColor: '#eee',
  },
  row: { flexDirection: 'row', alignItems: 'center', paddingVertical: 6, gap: 8 },
  rowLabel: { fontSize: 13, color: '#888', width: 90 },
  rowValue: { fontSize: 13, color: '#222', flex: 1, fontWeight: '500' },
  action: {
    flexDirection: 'row', alignItems: 'center', gap: 10,
    backgroundColor: '#fff', borderWidth: 1.5, borderRadius: 12,
    paddingHorizontal: 16, paddingVertical: 14, marginBottom: 10,
  },
  actionText: { flex: 1, fontSize: 15, fontWeight: '700' },
});