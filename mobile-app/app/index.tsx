import { router } from 'expo-router';
import { useEffect, useRef, useState, type ElementRef, type ReactNode } from 'react';
import {
  Linking,
  NativeScrollEvent,
  NativeSyntheticEvent,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { getPublicLanding, restoreSession } from '../lib/api';
import { useSiteIdentity } from '../components/SiteIdentityProvider';

const colors = {
  ink: '#1C2B3A',
  muted: '#5E6B72',
  paper: '#F4F5F1',
  white: '#FFFFFF',
  accent: '#B98A2E',
  accentDark: '#96701F',
  forest: '#2B4B3C',
  line: '#E1E0D6',
};

type LandingData = {
  site: { name: string; motto: string; logo_url: string };
  stats: { total_students: number; total_employers: number; total_internships: number; active_internships: number; completed_internships: number };
  featured_opportunities: Array<{ opportunity_id: number; title: string; description: string; academic_year: string; slots_available: number; company_name: string }>;
  partners: Array<{ company_name: string; industry: string | null; website: string | null }>;
};

const fallbackLanding: LandingData = {
  site: { name: 'Internship Management System', motto: 'Connecting Students with Opportunities', logo_url: '' },
  stats: { total_students: 0, total_employers: 0, total_internships: 0, active_internships: 0, completed_internships: 0 },
  featured_opportunities: [],
  partners: [],
};

export default function WelcomeScreen() {
  const [landing, setLanding] = useState(fallbackLanding);
  const { site } = useSiteIdentity();

  const openPartnerWebsite = async (website: string) => {
    const url = /^https?:\/\//i.test(website) ? website : `https://${website}`;
    try {
      await Linking.openURL(url);
    } catch {
      // A missing browser should not interrupt browsing the landing page.
    }
  };

  useEffect(() => {
    getPublicLanding().then((response) => setLanding(response)).catch(() => undefined);
    restoreSession().then((role) => {
      if (role === 'admin') {
        router.replace('/admin-dashboard');
      } else if (role === 'employer') {
        router.replace('/employer-dashboard');
      } else if (role === 'supervisor') {
        router.replace('/supervisor-dashboard');
      } else if (role) {
        router.replace('/dashboard');
      }
    });
  }, []);

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={styles.scrollContent} showsVerticalScrollIndicator={false}>
      <View style={styles.hero}>
        <Text style={styles.eyebrow}>STUDENT · INTERNSHIP · CAREER</Text>
        <Text style={styles.title}>Welcome to <Text style={styles.titleAccent}>{site.name}</Text></Text>
        <Text style={styles.subtitle}>{site.motto}</Text>
        <View style={styles.heroActions}>
          <Pressable onPress={() => router.push('/public-opportunities')} style={styles.heroPrimary}><Text style={styles.heroPrimaryText}>Browse Opportunities</Text></Pressable>
          <Pressable onPress={() => router.push('/login')} style={styles.heroSecondary}><Text style={styles.heroSecondaryText}>Login</Text></Pressable>
        </View>
        <View style={styles.pathCard}>
          <View style={styles.pathSteps}><Text style={styles.pathNode}>Student</Text><View style={styles.pathLine}/><Text style={styles.pathNode}>Internship</Text><View style={styles.pathLine}/><Text style={styles.pathNodeEnd}>Career</Text></View>
          <View style={styles.pathCount}><Text style={styles.pathNumber}>{landing.stats.active_internships.toLocaleString()}</Text><Text style={styles.pathLabel}>Internships running right now</Text></View>
        </View>
      </View>

      <View style={styles.statsSection}>
        <Stat value={landing.stats.total_students} label="Students registered" />
        <Stat value={landing.stats.total_employers} label="Partner employers" />
        <Stat value={landing.stats.total_internships} label="Total internships" />
        <Stat value={landing.stats.completed_internships} label="Completed internships" />
      </View>

      <View style={styles.section}>
        <Text style={styles.sectionTitle}>How It Works</Text>
        <Text style={styles.sectionSubtitle}>A simple process to get you started with your internship journey</Text>
        {[
          ['01', 'Get your account', 'Your administrator creates your student account and provides your sign-in details.'],
          ['02', 'Browse opportunities', 'Explore available internship opportunities from partner companies.'],
          ['03', 'Get assigned', 'Get matched with an employer and start your internship journey.'],
          ['04', 'Submit reports', 'Submit your internship reports and get evaluated by your employer.'],
        ].map(([number, title, description]) => <View key={number} style={styles.step}>
          <View style={styles.stepMarker}><Text style={styles.stepNumber}>{number}</Text></View>
          <View style={styles.stepCopy}><Text style={styles.stepTitle}>{title}</Text><Text style={styles.stepDescription}>{description}</Text></View>
        </View>)}
      </View>

      {landing.featured_opportunities.length ? <View style={styles.opportunitiesSection}>
        <Text style={styles.sectionTitle}>Featured Opportunities</Text>
        <Text style={styles.sectionSubtitle}>Open positions from partner companies</Text>
        <LandingCarousel
          accessibilityLabel="Featured internship opportunities"
          items={landing.featured_opportunities}
          renderItem={(opportunity) => <View style={styles.opportunity}>
            <View style={styles.opportunityHeading}><Text style={styles.opportunityTitle}>{opportunity.title}</Text><Text style={styles.openBadge}>Open</Text></View>
            <Text style={styles.opportunityCompany}>{opportunity.company_name}</Text>
            {opportunity.description ? <Text numberOfLines={3} style={styles.opportunityDescription}>{opportunity.description}</Text> : null}
            <Text style={styles.opportunityMeta}>{opportunity.slots_available} slots · {opportunity.academic_year}</Text>
            <Pressable onPress={() => router.push('/login')} style={styles.applyButton}><Text style={styles.applyButtonText}>Login to Apply</Text></Pressable>
          </View>}
        />
        <Pressable onPress={() => router.push('/public-opportunities')} style={styles.viewAllButton}>
          <Text style={styles.viewAllText}>View all opportunities</Text>
        </Pressable>
      </View> : null}

      {landing.partners.length ? <View style={styles.partnersSection}>
        <Text style={styles.sectionTitle}>Our Partner Companies</Text>
        <Text style={styles.sectionSubtitle}>Trusted companies providing internship opportunities</Text>
        <LandingCarousel
          accessibilityLabel="Partner companies"
          items={landing.partners}
          renderItem={(partner) => <View style={[styles.partner, styles.partnerSlide]}>
            <View style={styles.partnerMark}><Text style={styles.partnerInitial}>{partner.company_name.charAt(0).toUpperCase()}</Text></View>
            <View style={styles.partnerCopy}><Text style={styles.partnerName}>{partner.company_name}</Text>{partner.industry ? <Text style={styles.partnerIndustry}>{partner.industry}</Text> : null}</View>
            {partner.website ? <Pressable onPress={() => openPartnerWebsite(partner.website || '')} style={styles.partnerWebsite}><Text style={styles.partnerWebsiteText}>View Website</Text></Pressable> : null}
          </View>}
        />
      </View> : null}

      <View style={styles.bottomCta}><Text style={styles.bottomCtaTitle}>Ready to Start Your Internship Journey?</Text><Text style={styles.bottomCtaText}>Student accounts are created by your administrator. Sign in with the details they provide.</Text><Pressable onPress={() => router.push('/login')} style={styles.bottomCtaButton}><Text style={styles.bottomCtaButtonText}>Login</Text></Pressable></View>
      </ScrollView>
    </SafeAreaView>
  );
}

function Stat({ value, label }: { value: number; label: string }) {
  return <View style={styles.stat}>
    <Text style={styles.statNumber}>{value.toLocaleString()}</Text>
    <Text style={styles.statLabel}>{label}</Text>
  </View>;
}

function LandingCarousel<T extends { opportunity_id?: number; company_name?: string }>({ items, accessibilityLabel, renderItem }: { items: T[]; accessibilityLabel: string; renderItem: (item: T) => ReactNode }) {
  const [width, setWidth] = useState(0);
  const [activeIndex, setActiveIndex] = useState(0);
  const scrollRef = useRef<ElementRef<typeof ScrollView>>(null);

  useEffect(() => {
    if (items.length < 2 || width <= 0) return undefined;
    const timer = setInterval(() => {
      const next = (activeIndex + 1) % items.length;
      scrollRef.current?.scrollTo({ x: next * width, animated: true });
      setActiveIndex(next);
    }, 4500);
    return () => clearInterval(timer);
  }, [activeIndex, items.length, width]);

  const showSlide = (index: number) => {
    const next = (index + items.length) % items.length;
    setActiveIndex(next);
    scrollRef.current?.scrollTo({ x: next * width, animated: true });
  };
  const onScrollEnd = (event: NativeSyntheticEvent<NativeScrollEvent>) => {
    if (width > 0) setActiveIndex(Math.min(items.length - 1, Math.round(event.nativeEvent.contentOffset.x / width)));
  };

  return <View onLayout={(event) => setWidth(event.nativeEvent.layout.width)}>
    <ScrollView
      ref={scrollRef}
      accessibilityLabel={accessibilityLabel}
      horizontal
      nestedScrollEnabled
      pagingEnabled
      showsHorizontalScrollIndicator={false}
      onMomentumScrollEnd={onScrollEnd}
    >
      {items.map((item, index) => <View key={item.opportunity_id ?? item.company_name ?? index} style={{ width }}>
        {renderItem(item)}
      </View>)}
    </ScrollView>
    {items.length > 1 ? <View style={styles.carouselControls}>
      <Pressable accessibilityRole="button" accessibilityLabel={`Previous ${accessibilityLabel.toLowerCase().replace(/s$/, '')}`} onPress={() => showSlide(activeIndex - 1)} style={styles.carouselArrow}><Text style={styles.carouselArrowText}>‹</Text></Pressable>
      <View style={styles.carouselDots}>
        {items.map((item, index) => <Pressable
          key={item.opportunity_id ?? item.company_name ?? index}
          accessibilityRole="button"
          accessibilityLabel={`Show slide ${index + 1} of ${items.length}`}
          accessibilityState={{ selected: activeIndex === index }}
          onPress={() => showSlide(index)}
          style={[styles.carouselDot, activeIndex === index && styles.carouselDotActive]}
        />)}
      </View>
      <Pressable accessibilityRole="button" accessibilityLabel={`Next ${accessibilityLabel.toLowerCase().replace(/s$/, '')}`} onPress={() => showSlide(activeIndex + 1)} style={styles.carouselArrow}><Text style={styles.carouselArrowText}>›</Text></Pressable>
    </View> : null}
  </View>;
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.paper },
  keyboardView: { flex: 1 },
  scrollContent: { flexGrow: 1, paddingBottom: 32 },
  hero: { backgroundColor: colors.paper, paddingHorizontal: 24, paddingTop: 24, paddingBottom: 24 },
  eyebrow: { color: colors.accent, fontSize: 11, fontWeight: '800', letterSpacing: 1.5 },
  title: { color: colors.ink, fontFamily: 'Georgia', fontSize: 31, fontWeight: '700', lineHeight: 38, marginTop: 10 },
  titleAccent: { color: colors.accent },
  subtitle: { color: colors.muted, fontSize: 15, lineHeight: 23, marginTop: 10 },
  heroActions: { flexDirection: 'row', gap: 10, marginTop: 18 },
  heroPrimary: { alignItems: 'center', backgroundColor: colors.accent, borderColor: colors.accent, borderRadius: 7, borderWidth: 1, flex: 1, paddingVertical: 12 },
  heroPrimaryText: { color: colors.white, fontSize: 14, fontWeight: '800' },
  heroSecondary: { alignItems: 'center', borderColor: colors.accent, borderRadius: 7, borderWidth: 1, flex: 1, paddingVertical: 12 },
  heroSecondaryText: { color: colors.accentDark, fontSize: 14, fontWeight: '800' },
  pathCard: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 5, borderWidth: 1, marginTop: 20, padding: 18 },
  pathSteps: { alignItems: 'center', flexDirection: 'row', marginBottom: 16 },
  pathNode: { color: colors.muted, fontSize: 12, fontWeight: '700' },
  pathNodeEnd: { color: colors.forest, fontSize: 12, fontWeight: '700' },
  pathLine: { backgroundColor: colors.line, flex: 1, height: 1, marginHorizontal: 8 },
  pathCount: { borderTopColor: colors.line, borderTopWidth: 1, paddingTop: 14 },
  pathNumber: { color: colors.accent, fontFamily: 'Georgia', fontSize: 34, fontWeight: '700' },
  pathLabel: { color: colors.muted, fontSize: 12, marginTop: 3 },
  formCard: {
    backgroundColor: colors.white,
    borderColor: colors.line,
    borderRadius: 7,
    borderWidth: 1,
    marginHorizontal: 18,
    marginTop: 0,
    padding: 20,
  },
  formTitle: { color: colors.ink, fontSize: 23, fontWeight: '800' },
  formHint: { color: colors.muted, fontSize: 14, marginTop: 6, marginBottom: 18 },
  savedAccountsSection: { marginBottom: 18 },
  savedAccountsTitle: { color: colors.muted, fontSize: 12, fontWeight: '700', marginBottom: 7 },
  savedAccountRow: { alignItems: 'center', backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', marginTop: 6, minHeight: 52, paddingLeft: 12, paddingRight: 5 },
  savedAccountSelect: { flex: 1, justifyContent: 'center', minHeight: 48 },
  savedAccountLabel: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  savedAccountType: { color: colors.muted, fontSize: 10, marginTop: 2 },
  savedAccountRemove: { alignItems: 'center', borderRadius: 18, height: 36, justifyContent: 'center', width: 36 },
  savedAccountRemoveText: { color: colors.muted, fontSize: 22, lineHeight: 24 },
  loginTabs: { backgroundColor: '#F1F0E9', borderRadius: 7, flexDirection: 'row', marginBottom: 14, padding: 3 },
  loginTab: { alignItems: 'center', borderRadius: 6, flex: 1, paddingVertical: 9 },
  loginTabActive: { backgroundColor: colors.white },
  loginTabText: { color: colors.muted, fontSize: 12, fontWeight: '700' },
  loginTabTextActive: { color: colors.forest },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700', marginBottom: 7, marginTop: 12 },
  input: {
    backgroundColor: colors.white,
    borderColor: colors.line,
    borderRadius: 7,
    borderWidth: 1,
    color: colors.ink,
    fontSize: 15,
    paddingHorizontal: 14,
    paddingVertical: 12,
  },
  passwordRow: { justifyContent: 'center', position: 'relative' },
  passwordInput: { paddingRight: 76 },
  visibilityButton: { alignItems: 'center', bottom: 0, justifyContent: 'center', paddingHorizontal: 12, position: 'absolute', right: 0, top: 0 },
  visibilityGlyph: { alignItems: 'center', height: 32, justifyContent: 'center', position: 'relative', width: 32 },
  visibilityEye: { color: colors.accentDark, fontSize: 19, lineHeight: 24 },
  visibilitySlash: { backgroundColor: colors.accentDark, height: 2, position: 'absolute', transform: [{ rotate: '-42deg' }], width: 25 },
  rememberRow: { alignItems: 'center', flexDirection: 'row', gap: 9, marginTop: 14 },
  checkbox: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 4, borderWidth: 1, height: 20, justifyContent: 'center', width: 20 },
  checkboxChecked: { backgroundColor: colors.forest, borderColor: colors.forest },
  checkboxMark: { color: colors.white, fontSize: 13, fontWeight: '800', lineHeight: 16 },
  rememberText: { color: colors.muted, flex: 1, fontSize: 12 },
  forgotLink: { alignSelf: 'flex-end', marginTop: 12, paddingVertical: 5 },
  forgotLinkText: { color: colors.accentDark, fontSize: 12, fontWeight: '700' },
  actionRow: { flexDirection: 'row', justifyContent: 'center', marginTop: 22 },
  primaryButton: {
    alignItems: 'center',
    backgroundColor: colors.accent,
    borderRadius: 7,
    justifyContent: 'center',
    paddingVertical: 15,
    width: 120,
    marginRight: 12,
  },
  pressed: { backgroundColor: colors.accentDark },
  primaryButtonText: { color: colors.white, fontSize: 15, fontWeight: '800' },
  registerButton: {
    alignItems: 'center',
    borderColor: colors.accent,
    borderRadius: 7,
    borderWidth: 1,
    paddingVertical: 14,
    width: 120,
  },
  secondaryPressed: { backgroundColor: '#F1F0E9' },
  registerButtonText: { color: colors.accentDark, fontSize: 15, fontWeight: '800' },
  demoNote: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 18, textAlign: 'center' },
  error: { color: '#B45F4B', fontSize: 12, lineHeight: 18, marginTop: 14, textAlign: 'center' },
  success: { backgroundColor: '#E5F2EB', borderRadius: 8, color: '#4B816A', fontSize: 12, lineHeight: 18, marginBottom: 16, padding: 10 },
  statsSection: { backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', marginTop: 24, padding: 16 },
  stat: { borderTopColor: colors.accent, borderTopWidth: 2, marginBottom: 12, paddingHorizontal: 6, paddingTop: 10, width: '48%' },
  statNumber: { color: colors.ink, fontFamily: 'Georgia', fontSize: 24, fontWeight: '700', textAlign: 'center' },
  statLabel: { color: colors.muted, fontSize: 11, marginTop: 3, textAlign: 'center' },
  section: { paddingHorizontal: 22, paddingVertical: 28 },
  sectionTitle: { color: colors.ink, fontFamily: 'Georgia', fontSize: 25, fontWeight: '700', textAlign: 'center' },
  sectionSubtitle: { color: colors.muted, fontSize: 13, lineHeight: 19, marginBottom: 18, marginTop: 7, textAlign: 'center' },
  step: { alignItems: 'flex-start', flexDirection: 'row', gap: 12, marginTop: 15 },
  stepMarker: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.accent, borderRadius: 20, borderWidth: 1, height: 40, justifyContent: 'center', width: 40 },
  stepNumber: { color: colors.accentDark, fontSize: 11, fontWeight: '800' },
  stepCopy: { flex: 1, paddingTop: 2 },
  stepTitle: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  stepDescription: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 4 },
  opportunitiesSection: { backgroundColor: colors.white, paddingHorizontal: 22, paddingVertical: 28 },
  opportunity: { backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginTop: 10, padding: 14 },
  opportunityHeading: { alignItems: 'flex-start', flexDirection: 'row', gap: 8, justifyContent: 'space-between' },
  opportunityTitle: { color: colors.ink, flex: 1, fontSize: 14, fontWeight: '700' },
  openBadge: { backgroundColor: '#EDF7F3', borderRadius: 10, color: colors.forest, fontSize: 10, fontWeight: '700', overflow: 'hidden', paddingHorizontal: 8, paddingVertical: 3 },
  opportunityCompany: { color: colors.muted, fontSize: 12, marginTop: 6 },
  opportunityDescription: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 8 },
  opportunityMeta: { color: colors.muted, fontSize: 11, marginTop: 10 },
  applyButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 6, marginTop: 12, paddingVertical: 10 },
  applyButtonText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  viewAllButton: { alignItems: 'center', borderColor: colors.accent, borderRadius: 7, borderWidth: 1, marginTop: 16, paddingVertical: 11 },
  viewAllText: { color: colors.accentDark, fontSize: 12, fontWeight: '800' },
  partnersSection: { paddingHorizontal: 22, paddingVertical: 28 },
  partner: { alignItems: 'center', backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, flexDirection: 'row', gap: 12, marginTop: 8, padding: 12 },
  partnerSlide: { minHeight: 100 },
  partnerMark: { alignItems: 'center', backgroundColor: colors.paper, borderRadius: 22, height: 44, justifyContent: 'center', width: 44 },
  partnerInitial: { color: colors.forest, fontFamily: 'Georgia', fontSize: 18, fontWeight: '700' },
  partnerCopy: { flex: 1 },
  partnerName: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  partnerIndustry: { color: colors.muted, fontSize: 11, marginTop: 3 },
  partnerWebsite: { alignSelf: 'flex-start', marginTop: 8, paddingVertical: 4 },
  partnerWebsiteText: { color: colors.accentDark, fontSize: 11, fontWeight: '800' },
  carouselControls: { alignItems: 'center', flexDirection: 'row', justifyContent: 'center', marginTop: 10 },
  carouselArrow: { alignItems: 'center', borderColor: colors.line, borderRadius: 20, borderWidth: 1, height: 34, justifyContent: 'center', width: 34 },
  carouselArrowText: { color: colors.forest, fontSize: 24, lineHeight: 27 },
  carouselDots: { alignItems: 'center', flexDirection: 'row', gap: 7, marginHorizontal: 14 },
  carouselDot: { backgroundColor: '#C6C9C2', borderRadius: 5, height: 8, width: 8 },
  carouselDotActive: { backgroundColor: colors.accent, width: 18 },
  bottomCta: { alignItems: 'center', backgroundColor: colors.forest, marginTop: 12, paddingHorizontal: 24, paddingVertical: 28 },
  bottomCtaTitle: { color: colors.white, fontFamily: 'Georgia', fontSize: 22, fontWeight: '700', textAlign: 'center' },
  bottomCtaText: { color: '#E2E8E0', fontSize: 13, lineHeight: 19, marginTop: 8, textAlign: 'center' },
  bottomCtaButton: { backgroundColor: colors.accent, borderRadius: 7, marginTop: 16, paddingHorizontal: 22, paddingVertical: 11 },
  bottomCtaButtonText: { color: colors.white, fontSize: 13, fontWeight: '800' },
});
