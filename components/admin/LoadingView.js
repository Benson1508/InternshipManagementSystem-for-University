// components/admin/LoadingView.js
import React from 'react';
import { View, Text, ActivityIndicator, StyleSheet } from 'react-native';

export default function LoadingView({ message = 'Loading...' }) {
  return (
    <View style={styles.wrap}>
      <ActivityIndicator size="large" color="#D32F2F" />
      <Text style={styles.text}>{message}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { paddingVertical: 60, alignItems: 'center', justifyContent: 'center' },
  text: { marginTop: 12, color: '#666', fontSize: 14 },
});