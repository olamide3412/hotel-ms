import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useHotelFeatures() {
    const page = usePage();

    const features = computed(() => {
        return page.props.activeHotel?.features || page.props.activeHotelFeatures || {};
    });

    const hasFeature = (key) => {
        const map = features.value;
        if (Object.prototype.hasOwnProperty.call(map, key)) {
            return Boolean(map[key]);
        }
        return true;
    };

    return {
        features,
        hasFeature,
    };
}

