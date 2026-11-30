// screens/dashboards/StudentDashboard.js
import React, { useEffect, useState } from 'react';
import { View, Text, StyleSheet } from 'react-native';
import DashboardLayout from '../../components/DashboardLayout';
import { Card, StatCard, SectionTitle } from '../../components/card';
import api from '../../services/api';

export default function StudentDashboard({ user, onLogout }) {
  const [stats, setStats] = useState({ internships: 0, reports: 0, opportunities: 0 });
  const [myInternships, setMyInternships] = useState([]);

  useEffect(() => {
    // Placeholder — wire real endpoints when ready
    // api.get('/student/stats.php') ...
  }, []);

  return (
    <DashboardLayout
      title="Student Dashboard"
      subtitle={user?.name}
      roleColor="#1976D2"
      user={user}
      onLogout={onLogout}
    >
      <Card>
        <Text style={styles.name}>{user?.name}</Text>
        <Text style={styles.meta}>Student No: {user?.studentNumber}</Text>
        <Text style={styles.meta}>Reg No: {user?.registrationNumber}</Text>
        <Text style={styles.meta}>Course: {user?.course}</Text>
      </Card>

      <View style={styles.statsRow}>
        <StatCard label="My Internships" value={stats.internships} color="#1976D2" />
        <StatCard label="Reports" value={stats.reports} color="#388E3C" />
        <StatCard label="Open Slots" value={stats.opportunities} color="#F57C00" />
      </View>

      <SectionTitle>My Internships</SectionTitle>
      {myInternships.length === 0 ? (
        <Card>
          <Text style={styles.empty}>No internships yet.</Text>
        </Card>
      ) : (
        myInternships.map((i) => (
          <Card key={i.id}>
            <Text style={styles.itemTitle}>{i.title}</Text>
            <Text style={styles.meta}>{i.status}</Text>
          </Card>
        ))
      )}

      <SectionTitle>Quick Actions</SectionTitle>
      <Card><Text style={styles.action}> Submit Internship Report</Text></Card>
      <Card><Text style={styles.action}> Browse Opportunities</Text></Card>
    </DashboardLayout>
  );
}

const styles = StyleSheet.create({
  name: { fontSize: 18, fontWeight: 'bold', color: '#222' },
  meta: { fontSize: 14, color: '#555', marginTop: 4 },
  statsRow: { flexDirection: 'row', marginBottom: 14 },
  empty: { color: '#888', fontStyle: 'italic' },
  itemTitle: { fontSize: 16, fontWeight: '600', color: '#222' },
  action: { fontSize: 15, color: '#1976D2', fontWeight: '600' },
});