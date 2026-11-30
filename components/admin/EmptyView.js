// components/admin/EmptyView.js
import React from 'react';
import { View, Text, StyleSheet } from 'react-native';
import { Ionicons } from '@expo/vector-icons';

export default function EmptyView({ icon = 'folder-open-outline', title = 'Nothing here', subtitle }) {
  return (
    <View style={styles.wrap}>
      <Ionicons name={icon} size={56} color="#ccc" />
      <Text style={styles.title}>{title}</Text>
      {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { paddingVertical: 60, alignItems: 'center' },
  title: { fontSize: 16, fontWeight: '700', color: '#666', marginTop: 12 },
  subtitle: { fontSize: 13, color: '#999', marginTop: 4, textAlign: 'center', paddingHorizontal: 24 },
});