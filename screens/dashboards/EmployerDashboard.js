// screens/dashboards/EmployerDashboard.js
import React, { useState } from 'react';
import { View, Text, StyleSheet } from 'react-native';
import DashboardLayout from '../../components/DashboardLayout';
import { Card, StatCard, SectionTitle } from '../../components/card';

export default function EmployerDashboard({ user, onLogout }) {
  const [stats] = useState({ opportunities: 0, interns: 0, evaluations: 0 });

  return (
    <DashboardLayout
      title="Employer Dashboard"
      subtitle={user?.companyName}
      roleColor="#388E3C"
      user={user}
      onLogout={onLogout}
    >
      <Card>
        <Text style={styles.name}>{user?.companyName}</Text>
        <Text style={styles.meta}>Industry: {user?.industry}</Text>
        <Text style={styles.meta}>Contact: {user?.contactName}</Text>
        <Text style={styles.meta}>Email: {user?.email}</Text>
      </Card>

      <View style={styles.statsRow}>
        <StatCard label="Opportunities" value={stats.opportunities} color="#388E3C" />
        <StatCard label="Interns" value={stats.interns} color="#1976D2" />
        <StatCard label="Evaluations" value={stats.evaluations} color="#F57C00" />
      </View>

      <SectionTitle>Quick Actions</SectionTitle>
      <Card><Text style={styles.action}> Post New Opportunity</Text></Card>
      <Card><Text style={styles.action}> View My Interns</Text></Card>
      <Card><Text style={styles.action}> Submit Evaluation</Text></Card>
    </DashboardLayout>
  );
}

const styles = StyleSheet.create({
  name: { fontSize: 18, fontWeight: 'bold', color: '#222' },
  meta: { fontSize: 14, color: '#555', marginTop: 4 },
  statsRow: { flexDirection: 'row', marginBottom: 14 },
  action: { fontSize: 15, color: '#388E3C', fontWeight: '600' },
});