// components/admin/StatusPill.js
import React from 'react';
import { Text, View, StyleSheet } from 'react-native';

const COLORS = {
  active:    { bg: '#E8F5E9', fg: '#2E7D32' },
  disabled:  { bg: '#FFEBEE', fg: '#C62828' },
  pending:   { bg: '#FFF8E1', fg: '#F57F17' },
  approved:  { bg: '#E8F5E9', fg: '#2E7D32' },
  rejected:  { bg: '#FFEBEE', fg: '#C62828' },
  in_progress:{ bg: '#E3F2FD', fg: '#1565C0' },
  completed: { bg: '#E8F5E9', fg: '#2E7D32' },
  open:      { bg: '#E8F5E9', fg: '#2E7D32' },
  closed:    { bg: '#ECEFF1', fg: '#455A64' },
};

export default function StatusPill({ status }) {
  const c = COLORS[status] || { bg: '#ECEFF1', fg: '#455A64' };
  return (
    <View style={[styles.pill, { backgroundColor: c.bg }]}>
      <Text style={[styles.text, { color: c.fg }]}>
        {(status || '').replace('_', ' ').toUpperCase()}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  pill: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 12, alignSelf: 'flex-start' },
  text: { fontSize: 11, fontWeight: '700', letterSpacing: 0.4 },
});