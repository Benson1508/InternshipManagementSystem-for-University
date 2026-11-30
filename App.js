// App.js
import React, { useState, useEffect } from 'react';
import { View, ActivityIndicator, StyleSheet } from 'react-native';
import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import LoginScreen from './screens/LoginScreen';
import ForgotPasswordScreen from './screens/ForgotPasswordScreen';

import AdminNavigator from './screens/dashboards/AdminNavigator';
import EmployerDashboard from './screens/dashboards/EmployerDashboard';
import StudentDashboard from './screens/dashboards/StudentDashboard';

import { getData, removeData } from './utils/storage';

const Stack = createNativeStackNavigator();

export default function App() {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  // Check login status on app start
  useEffect(() => {
    (async () => {
      try {
        const userData = await getData('userData');
        if (userData) setUser(userData);
      } catch (e) {
        console.error('checkLoginStatus error:', e);
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  const handleLogin = (userData) => {
    setUser(userData);
  };

  const handleLogout = async () => {
    try {
      await removeData('userToken');
      await removeData('userData');
      // Remembered credentials intentionally survive logout.
    } catch (e) {
      console.error('logout cleanup error:', e);
    } finally {
      setUser(null);
    }
  };

  if (loading) {
    return (
      <View style={styles.loadingContainer}>
        <ActivityIndicator size="large" color="#1976D2" />
      </View>
    );
  }

  return (
    <SafeAreaProvider>
      <NavigationContainer>
        <Stack.Navigator screenOptions={{ headerShown: false }}>
          {!user ? (
            // ---------- Auth Stack ----------
            <>
              <Stack.Screen name="Login">
                {(props) => <LoginScreen {...props} onLogin={handleLogin} />}
              </Stack.Screen>
              <Stack.Screen name="ForgotPassword" component={ForgotPasswordScreen} />
            </>
          ) : (
            // ---------- Authenticated Stack ----------
            <Stack.Screen name="DashboardRoot">
              {(props) => {
                if (user.role === 'admin') {
                  return <AdminNavigator {...props} user={user} onLogout={handleLogout} />;
                }
                if (user.role === 'employer') {
                  return <EmployerDashboard {...props} user={user} onLogout={handleLogout} />;
                }
                return <StudentDashboard {...props} user={user} onLogout={handleLogout} />;
              }}
            </Stack.Screen>
          )}
        </Stack.Navigator>
      </NavigationContainer>
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  loadingContainer: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    backgroundColor: '#F5F7FA',
  },
});