// screens/HomeScreen.js
import React, { useState, useEffect } from 'react';
import {
  StyleSheet,
  Text,
  View,
  TouchableOpacity,
  ScrollView,
  SafeAreaView,
  StatusBar,
  RefreshControl,
  Alert,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../services/api';
import { removeData, clearAllData } from '../utils/storage';

export default function HomeScreen({ user, onLogout }) {
  const [refreshing, setRefreshing] = useState(false);
  const [stats, setStats] = useState({
    internships: 12,
    applications: 5,
    interviews: 3,
  });

  // Mock internships data - replace with API call
  const internships = [
    {
      id: 1,
      title: 'Software Developer',
      company: 'Tech Corp',
      location: 'Remote',
      duration: '6 months',
    },
    {
      id: 2,
      title: 'Marketing Intern',
      company: 'Digital Agency',
      location: 'New York',
      duration: '3 months',
    },
    {
      id: 3,
      title: 'UI/UX Design',
      company: 'Creative Studio',
      location: 'San Francisco',
      duration: '4 months',
    },
  ];

  // Fetch user stats on load
  useEffect(() => {
    fetchStats();
  }, []);

  const fetchStats = async () => {
    try {
      // Uncomment when backend is ready
      // const response = await api.get('/dashboard/stats.php');
      // if (response.data.success) {
      //   setStats(response.data.data);
      // }
    } catch (error) {
      console.error('Error fetching stats:', error);
    }
  };

  const handleRefresh = async () => {
    setRefreshing(true);
    await fetchStats();
    setRefreshing(false);
  };

  const handleLogout = () => {
    Alert.alert(
      'Logout',
      'Are you sure you want to logout?',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Logout',
          style: 'destructive',
          onPress: async () => {
            try {
              await clearAllData();
              onLogout();
            } catch (error) {
              console.error('Logout error:', error);
            }
          },
        },
      ]
    );
  };

  return (
    <SafeAreaView style={styles.container}>
      <StatusBar style="auto" />
      <ScrollView
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={handleRefresh} />
        }
      >
        {/* Header */}
        <View style={styles.header}>
          <View>
            <Text style={styles.greeting}>Welcome back,</Text>
            <Text style={styles.userName}>
              {user?.FirstName || user?.name || 'User'} 
            </Text>
          </View>
          <TouchableOpacity style={styles.profileIcon} onPress={handleLogout}>
            <Ionicons name="log-out" size={24} color="#d32f2f" />
          </TouchableOpacity>
        </View>

        {/* Stats Cards */}
        <View style={styles.statsContainer}>
          <View style={styles.statCard}>
            <Ionicons name="briefcase" size={30} color="#1976D2" />
            <Text style={styles.statNumber}>{stats.internships}</Text>
            <Text style={styles.statLabel}>Internships</Text>
          </View>
          <View style={styles.statCard}>
            <Ionicons name="document-text" size={30} color="#4CAF50" />
            <Text style={styles.statNumber}>{stats.applications}</Text>
            <Text style={styles.statLabel}>Applications</Text>
          </View>
          <View style={styles.statCard}>
            <Ionicons name="calendar" size={30} color="#FF9800" />
            <Text style={styles.statNumber}>{stats.interviews}</Text>
            <Text style={styles.statLabel}>Interviews</Text>
          </View>
        </View>

        {/* Quick Actions */}
        <View style={styles.quickActions}>
          <TouchableOpacity style={[styles.actionButton, styles.primaryButton]}>
            <Ionicons name="add-circle" size={24} color="#fff" />
            <Text style={styles.actionButtonText}>Post Internship</Text>
          </TouchableOpacity>
          <TouchableOpacity style={[styles.actionButton, styles.secondaryButton]}>
            <Ionicons name="search" size={24} color="#1976D2" />
            <Text style={[styles.actionButtonText, styles.secondaryButtonText]}>
              Browse
            </Text>
          </TouchableOpacity>
        </View>

        {/* Recent Internships */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Recent Internships</Text>

          {internships.map((internship) => (
            <View key={internship.id} style={styles.internshipCard}>
              <View style={styles.internshipHeader}>
                <View>
                  <Text style={styles.internshipTitle}>
                    {internship.title}
                  </Text>
                  <Text style={styles.companyName}>
                    {internship.company}
                  </Text>
                </View>
                <View style={styles.badge}>
                  <Text style={styles.badgeText}>{internship.location}</Text>
                </View>
              </View>
              <View style={styles.internshipFooter}>
                <View style={styles.tag}>
                  <Ionicons name="time" size={16} color="#666" />
                  <Text style={styles.tagText}>{internship.duration}</Text>
                </View>
                <TouchableOpacity style={styles.viewButton}>
                  <Text style={styles.viewButtonText}>View Details →</Text>
                </TouchableOpacity>
              </View>
            </View>
          ))}
        </View>

        {/* Logout Button */}
        <TouchableOpacity style={styles.logoutButton} onPress={handleLogout}>
          <Ionicons name="log-out" size={20} color="#d32f2f" />
          <Text style={styles.logoutText}>Logout</Text>
        </TouchableOpacity>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#f5f5f5',
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 20,
    backgroundColor: '#fff',
    borderBottomWidth: 1,
    borderBottomColor: '#e0e0e0',
  },
  greeting: {
    fontSize: 14,
    color: '#666',
  },
  userName: {
    fontSize: 24,
    fontWeight: 'bold',
    color: '#333',
  },
  profileIcon: {
    padding: 8,
  },
  statsContainer: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    padding: 16,
  },
  statCard: {
    flex: 1,
    backgroundColor: '#fff',
    padding: 16,
    borderRadius: 10,
    alignItems: 'center',
    marginHorizontal: 4,
    elevation: 2,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.1,
    shadowRadius: 4,
  },
  statNumber: {
    fontSize: 24,
    fontWeight: 'bold',
    color: '#333',
    marginTop: 8,
  },
  statLabel: {
    fontSize: 12,
    color: '#666',
    marginTop: 4,
  },
  quickActions: {
    flexDirection: 'row',
    paddingHorizontal: 16,
    marginBottom: 20,
  },
  actionButton: {
    flex: 1,
    flexDirection: 'row',
    padding: 14,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
    marginHorizontal: 4,
  },
  primaryButton: {
    backgroundColor: '#1976D2',
  },
  secondaryButton: {
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: '#1976D2',
  },
  actionButtonText: {
    color: '#fff',
    fontWeight: 'bold',
    marginLeft: 8,
  },
  secondaryButtonText: {
    color: '#1976D2',
  },
  section: {
    paddingHorizontal: 16,
  },
  sectionTitle: {
    fontSize: 20,
    fontWeight: 'bold',
    color: '#333',
    marginBottom: 12,
  },
  internshipCard: {
    backgroundColor: '#fff',
    padding: 16,
    borderRadius: 10,
    marginBottom: 12,
    elevation: 2,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.1,
    shadowRadius: 4,
  },
  internshipHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 12,
  },
  internshipTitle: {
    fontSize: 18,
    fontWeight: 'bold',
    color: '#333',
  },
  companyName: {
    fontSize: 14,
    color: '#666',
    marginTop: 4,
  },
  badge: {
    backgroundColor: '#e3f2fd',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 12,
  },
  badgeText: {
    fontSize: 12,
    color: '#1976D2',
    fontWeight: '500',
  },
  internshipFooter: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  tag: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  tagText: {
    marginLeft: 4,
    color: '#666',
    fontSize: 14,
  },
  viewButton: {
    paddingVertical: 6,
    paddingHorizontal: 12,
  },
  viewButtonText: {
    color: '#1976D2',
    fontWeight: '600',
  },
  logoutButton: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    margin: 20,
    padding: 12,
    backgroundColor: '#ffebee',
    borderRadius: 10,
  },
  logoutText: {
    color: '#d32f2f',
    fontWeight: 'bold',
    marginLeft: 8,
  },
});