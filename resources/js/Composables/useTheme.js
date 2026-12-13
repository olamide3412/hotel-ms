import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useTheme() {
    const page = usePage();

    const themeSettings = computed(() => page.props.theme_settings || {});
    const primaryColor = computed(() => themeSettings.value.theme_primary_color || '#7B00FF');
    const secondaryColor = computed(() => themeSettings.value.theme_secondary_color || '#FBA43D');
    const darkHeadingColor = computed(() => themeSettings.value.theme_dark_mode_text_color || '#FFFFFF');

    const primaryBgStyle = computed(() => ({ backgroundColor: primaryColor.value }));
    const secondaryBgStyle = computed(() => ({ backgroundColor: secondaryColor.value }));
    const primaryTextStyle = computed(() => ({ color: primaryColor.value }));
    const secondaryTextStyle = computed(() => ({ color: secondaryColor.value }));

    return {
        themeSettings,
        primaryColor,
        secondaryColor,
        darkHeadingColor,
        primaryBgStyle,
        secondaryBgStyle,
        primaryTextStyle,
        secondaryTextStyle,
    };
}
