// পেজের খোলস: SafeArea + স্ক্রল + টেনে রিফ্রেশ
import { KeyboardAvoidingView, RefreshControl, ScrollView } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { spacing, useTheme } from '../theme';

// ট্যাবের ভেতরে উপরে হেডার আছে, তাই ডিফল্টে শুধু দুই পাশ; হেডারহীন পেজে edges দিন
export default function Screen({ children, onRefresh, refreshing = false, edges = ['left', 'right'], contentStyle }) {
  const { colors } = useTheme();

  return (
    <SafeAreaView edges={edges} style={{ flex: 1, backgroundColor: colors.background }}>
      <KeyboardAvoidingView behavior="padding" style={{ flex: 1 }}>
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={[{ flexGrow: 1, padding: spacing.lg, gap: spacing.md }, contentStyle]}
          refreshControl={
            onRefresh ? (
              <RefreshControl
                refreshing={refreshing}
                onRefresh={onRefresh}
                colors={[colors.primary]}
                progressBackgroundColor={colors.card}
              />
            ) : undefined
          }
        >
          {children}
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
