// screens/dashboards/AdminNavigator.js
import React from 'react';
import { createNativeStackNavigator } from '@react-navigation/native-stack';

import AdminDashboard            from './AdminDashboard';
import ManageUsersScreen         from '../admin/ManageUsersScreen';
import ManageEmployersScreen     from '../admin/ManageEmployersScreen';
import AllInternshipsScreen      from '../admin/AllInternshipsScreen';
import ApproveEvaluationsScreen  from '../admin/ApproveEvaluationsScreen';
import AuditLogsScreen           from '../admin/AuditLogsScreen';
import UserFormScreen            from '../admin/UserFormScreen';
import UserDetailScreen          from '../admin/UserDetailScreen';

const Stack = createNativeStackNavigator();

export default function AdminNavigator({ user, onLogout }) {
  return (
    <Stack.Navigator screenOptions={{ headerShown: false }}>
      <Stack.Screen name="AdminHome">
        {(props) => <AdminDashboard {...props} user={user} onLogout={onLogout} />}
      </Stack.Screen>
      <Stack.Screen name="ManageUsers"        component={ManageUsersScreen} />
      <Stack.Screen name="ManageEmployers"    component={ManageEmployersScreen} />
      <Stack.Screen name="AllInternships"     component={AllInternshipsScreen} />
      <Stack.Screen name="ApproveEvaluations" component={ApproveEvaluationsScreen} />
      <Stack.Screen name="AuditLogs"          component={AuditLogsScreen} />
      <Stack.Screen name="UserForm"           component={UserFormScreen} />
      <Stack.Screen name="UserDetail"         component={UserDetailScreen} />
    </Stack.Navigator>
  );
}