// screens/dashboards/AdminDashboard.js
import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, RefreshControl, ScrollView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import DashboardLayout from '../../components/DashboardLayout';
import { Card, StatCard, SectionTitle } from '../../components/card';
import api from '../../services/api';

const ACTIONS = [
  { key: 'ManageUsers',        icon: 'people-outline',         label: 'Manage Users',        color: '#D32F2F' },
  { key: 'ManageEmployers',    icon: 'business-outline',       label: 'Manage Employers',    color: '#388E3C' },
  { key: 'AllInternships',     icon: 'briefcase-outline',      label: 'View All Internships',color: '#1976D2' },
  { key: 'ApproveEvaluations', icon: 'checkmark-done-outline', label: 'Approve Evaluations', color: '#F57C00' },
  { key: 'AuditLogs',          icon: 'document-text-outline',  label: 'Audit Logs',          color: '#6A1B9A' },
];

export default function AdminDashboard({ user, onLogout, navigation }) {
  const [stats, setStats]         = useState({ users: 0, students: 0, employers: 0, internships: 0, pending_evaluations: 0 });
  const [loading, setLoading]     = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const fetchStats = useCallback(async () => {
    try {
      const res = await api.get('/admin/stats.php');
      if (res.data.success) setStats(res.data.data);
    } catch (e) {
      console.warn('Failed to load stats:', e.message);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { fetchStats(); }, [fetchStats]);

  const onRefresh = () => { setRefreshing(true); fetchStats(); };

  return (
    <DashboardLayout
      title="Admin Dashboard"
      subtitle={user?.name}
      roleColor="#D32F2F"
      user={user}
      onLogout={onLogout}
    >
      <ScrollView
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
        showsVerticalScrollIndicator={false}
      >
        {/* Profile card */}
        <Card>
          <Text style={styles.name}>Administrator</Text>
          <Text style={styles.meta}>Email: {user?.email}</Text>
          <Text style={styles.meta}>Scope: {user?.adminScope || 'main'}</Text>
        </Card>

        {/* Stats row 1 */}
        {loading ? (
          <View style={styles.loadingWrap}>
            <ActivityIndicator color="#D32F2F" />
          </View>
        ) : (
          <>
            <View style={styles.statsRow}>
              <StatCard label="Users"     value={stats.users}     color="#D32F2F" />
              <StatCard label="Students"  value={stats.students}  color="#1976D2" />
              <StatCard label="Employers" value={stats.employers} color="#388E3C" />
            </View>
            <View style={styles.statsRow}>
              <StatCard label="Internships"        value={stats.internships}         color="#1976D2" />
              <StatCard label="Pending Evals"      value={stats.pending_evaluations} color="#F57C00" />
              <View style={{ flex: 1, marginHorizontal: 4 }} />
            </View>
          </>
        )}

        {/* Actions */}
        <SectionTitle>Management</SectionTitle>
        {ACTIONS.map((a) => (
          <TouchableOpacity
            key={a.key}
            style={styles.actionRow}
            onPress={() => navigation.navigate(a.key)}
            activeOpacity={0.7}
          >
            <View style={[styles.actionIcon, { backgroundColor: a.color + '18' }]}>
              <Ionicons name={a.icon} size={22} color={a.color} />
            </View>
            <Text style={styles.actionLabel}>{a.label}</Text>
            <Ionicons name="chevron-forward" size={20} color="#bbb" />
          </TouchableOpacity>
        ))}
      </ScrollView>
    </DashboardLayout>
  );
}

const styles = StyleSheet.create({
  name: { fontSize: 18, fontWeight: 'bold', color: '#222' },
  meta: { fontSize: 14, color: '#555', marginTop: 4 },
  statsRow: { flexDirection: 'row', marginBottom: 14 },
  loadingWrap: { paddingVertical: 30, alignItems: 'center' },
  actionRow: {
    flexDirection: 'row', alignItems: 'center',
    backgroundColor: '#fff', borderRadius: 12, padding: 14,
    marginBottom: 10, borderWidth: 1, borderColor: '#eee',
  },
  actionIcon: {
    width: 44, height: 44, borderRadius: 22,
    alignItems: 'center', justifyContent: 'center', marginRight: 12,
  },
  actionLabel: { flex: 1, fontSize: 15, fontWeight: '600', color: '#222' },
});