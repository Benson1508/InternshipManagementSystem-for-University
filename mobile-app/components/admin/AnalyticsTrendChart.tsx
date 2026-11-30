import { useState } from 'react';
import { LayoutChangeEvent, StyleSheet, Text, View } from 'react-native';

export type TrendRow = { month: string | number; internships?: number | string; students?: number | string; evaluations?: number | string };

const series = [
  { key: 'internships', label: 'Internships', color: '#3E6291' },
  { key: 'students', label: 'Students', color: '#4B816A' },
  { key: 'evaluations', label: 'Evaluations', color: '#D08770' },
] as const;
const chartHeight = 148;
const topInset = 10;
const sideInset = 6;

export default function AnalyticsTrendChart({ data, year }: { data: TrendRow[]; year: number }) {
  const [plotWidth, setPlotWidth] = useState(0);
  const maximum = Math.max(1, ...data.flatMap((row) => series.map((item) => Number(row[item.key] || 0))));
  const plotBottom = chartHeight - 12;
  const plotHeight = plotBottom - topInset;
  const pointFor = (index: number, value: number) => ({
    x: sideInset + index * Math.max(0, plotWidth - sideInset * 2) / Math.max(1, data.length - 1),
    y: topInset + (1 - value / maximum) * plotHeight,
  });
  const onLayout = (event: LayoutChangeEvent) => setPlotWidth(event.nativeEvent.layout.width);

  return <View style={styles.panel}>
    <Text style={styles.title}>Monthly Trends · {year}</Text>
    <View style={styles.legend}>{series.map((item) => <View key={item.key} style={styles.legendItem}>
      <View style={[styles.legendDot, { backgroundColor: item.color }]} />
      <Text style={styles.legendText}>{item.label}</Text>
    </View>)}</View>
    {data.length ? <>
      <View accessibilityLabel={`Monthly internship, student, and evaluation trends for ${year}`} style={styles.plot} onLayout={onLayout}>
        {[0, 1, 2, 3].map((line) => <View key={line} style={[styles.gridLine, { top: topInset + line * plotHeight / 3 }]} />)}
        {plotWidth > 0 ? series.map((item) => {
          const points = data.map((row, index) => pointFor(index, Number(row[item.key] || 0)));
          return <View key={item.key} pointerEvents="none" style={StyleSheet.absoluteFill}>
            {points.slice(0, -1).map((point, index) => {
              const next = points[index + 1];
              const length = Math.hypot(next.x - point.x, next.y - point.y);
              const angle = Math.atan2(next.y - point.y, next.x - point.x);
              return <View key={`${item.key}-line-${index}`} style={[styles.line, {
                backgroundColor: item.color,
                left: (point.x + next.x - length) / 2,
                top: (point.y + next.y - 2) / 2,
                width: length,
                transform: [{ rotate: `${angle}rad` }],
              }]} />;
            })}
            {points.map((point, index) => <View key={`${item.key}-point-${index}`} style={[styles.point, {
              backgroundColor: item.color,
              left: point.x - 3,
              top: point.y - 3,
            }]} />)}
          </View>;
        }) : null}
      </View>
      <View style={styles.months}>{data.map((row) => <Text key={String(row.month)} numberOfLines={1} style={styles.month}>{String(row.month)}</Text>)}</View>
    </> : <Text style={styles.empty}>No monthly data available.</Text>}
  </View>;
}

const styles = StyleSheet.create({
  panel: { backgroundColor: '#FFFFFF', borderColor: '#E3E9F0', borderRadius: 8, borderWidth: 1, marginBottom: 10, padding: 13 },
  title: { color: '#2F3B52', fontSize: 14, fontWeight: '800', marginBottom: 10 },
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginBottom: 8 },
  legendItem: { alignItems: 'center', flexDirection: 'row', gap: 5 },
  legendDot: { borderRadius: 4, height: 8, width: 8 },
  legendText: { color: '#6B7789', fontSize: 10 },
  plot: { height: chartHeight, overflow: 'hidden', position: 'relative' },
  gridLine: { backgroundColor: '#E9EDF2', height: 1, left: 0, position: 'absolute', right: 0 },
  line: { height: 2, position: 'absolute' },
  point: { borderColor: '#FFFFFF', borderRadius: 4, borderWidth: 1, height: 7, position: 'absolute', width: 7 },
  months: { flexDirection: 'row', justifyContent: 'space-between', paddingTop: 4 },
  month: { color: '#6B7789', flex: 1, fontSize: 8, textAlign: 'center' },
  empty: { color: '#6B7789', fontSize: 12, paddingVertical: 16 },
});
