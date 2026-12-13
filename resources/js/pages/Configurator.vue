<script setup lang="ts">
import ProductSheetLink from '@/components/ProductSheetLink.vue';
import { modelName } from '@/lib/vehicle-transform';
import { christmasGiftCents } from '@/lib/promotion-price';
import { statisticSessionUuid, statisticReferrer, trackVisitorEntry } from '@/lib/visitorStatistics';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import MobileVehiclePicker from '@/components/MobileVehiclePicker.vue';
import ConfiguratorProductCard from '@/components/ConfiguratorProductCard.vue';
import CartProductTitle from '@/components/CartProductTitle.vue';
import PromotionPrice from '@/components/PromotionPrice.vue';
import ProductDiscountEditor from '@/components/ProductDiscountEditor.vue';
import HomeBetaContent from '@/components/HomeBetaContent.vue';
import HeaderSnow from '@/components/HeaderSnow.vue';
import ItalianStoreHeader from '@/components/ItalianStoreHeader.vue';
import ItalianStoreFooter from '@/components/ItalianStoreFooter.vue';

type VariantChoice = {
    id: number;
    title: string;
    color: string | null;
    sku: string | null;
    shopifyVariantId: string | null;
    price: number;
    image: string | null;
    dashboardVariant: string | null;
};

type DashboardImage = { url: string; variant: string | null };

type Variant = VariantChoice & {
    colorOptions: VariantChoice[];
};

type Vehicle = {
    id: number;
    handle: string;
    title: string;
    brand: string | null;
    model: string | null;
    yearFrom: number | null;
    yearTo: number | null;
    din: string | null;
    image: string | null;
    originalDashboardImages: DashboardImage[];
    variants: Variant[];
};

type SimpleOption = {
    key: string;
    productHandle?: string;
    productId?: number | null;
    variantId?: number | null;
    title: string;
    sourceTitle?: string;
    productTitle?: string;
    variantTitle?: string | null;
    price: number;
    image?: string | null;
    shopifyVariantId?: string | null;
    sku?: string | null;
    subtype?: string | null;
    location?: string | null;
    installationRaw?: string | null;
    isStandard?: boolean;
    isDashcam?: boolean;
    isStandardFront?: boolean;
    isFront?: boolean;
    isRear?: boolean;
    brand?: string | null;
    model?: string | null;
    yearFrom?: number | null;
    yearTo?: number | null;
    variants?: VariantChoice[];
};

type InstallationZone = {
    id: number;
    name: string;
    installerAddress: string | null;
    installerPhone: string | null;
    postalRanges: Array<{ from: string; to: string }>;
    productHandles: string[];
    productPrices: Record<string, number>;
    productTitles: Record<string, string>;
};

type SpeakerOption = SimpleOption & {
    handle: string;
    productTitle: string;
    sizes: string[];
    categories: string[];
};

type CustomProduct = {
    key: string;
    productId: number;
    variantId: number | null;
    title: string;
    variantTitle: string | null;
    category: string;
    sku: string | null;
    shopifyVariantId: string | null;
    price: number;
    image: string | null;
    brand: string | null;
    model: string | null;
    yearFrom: number | null;
    yearTo: number | null;
};

type ProductDetails = {
    id: number;
    handle: string;
    category: string;
    title: string;
    bodyHtml: string;
    images: string[];
    features: Array<{ label: string; value: string }>;
    variants: Array<{ id: number; title: string | null; price: number; image: string | null }>;
    price: number;
};

type ProductDetailsView = {
    productId: number;
    category: 'screen' | 'camera' | 'speaker' | 'accessory';
    key: string;
    details: ProductDetails | null;
    variantId: number | null;
    loading: boolean;
    error: string;
};

type SharedConfigurationPayload = {
    mode?: 'specific' | 'universal' | null;
    din?: '1DIN' | '2DIN' | null;
    brand: string | null;
    model: string | null;
    year: number | null;
    screens: Array<{ product: string; variant: string }>;
    cameras: string[];
    speakers: string[];
    customProducts: string[];
    quantities?: Record<string, number>;
    importCosts?: Record<string, number>;
    importTotal?: number;
    installation: string | null;
    postalCode: string | null;
    serviceZone: string | null;
    precheck: string | null;
};

type TranslationTree = {
    [key: string]: string | TranslationTree;
};

type VehicleImageMapping = {
    brand: string;
    model: string;
    yearFrom: number;
    yearTo: number;
    image: string;
};

const props = defineProps<{
    locale: 'es' | 'it' | 'en';
    homeBeta?: boolean;
    promotionProducts?: Array<{ id: number; discountPercent: number; christmasDiscountCents?: number; discountVariantId: number | null; singleQuantity: boolean }>;
    stockProducts?: InstanceType<typeof HomeBetaContent>['$props']['products'];
    italianCheckoutEnabled?: boolean;
    italianCheckoutIsTest?: boolean;
    translations: TranslationTree;
    customProducts: CustomProduct[];
    vehicles: Vehicle[];
    vehicleCompatibility: Array<{
        brand: string | null;
        model: string | null;
        yearFrom: number | null;
        yearTo: number | null;
    }>;
    universalScreens: Vehicle[];
    cameraOptions: SimpleOption[];
    speakerOptions: SpeakerOption[];
    installationOptions: SimpleOption[];
    installationZones: InstallationZone[];
    vehicleImageMappings: VehicleImageMapping[];
    brandImages: string[];
    stockSelection?: { id: number; handle: string; category: string; variantId: number | null; brand: string | null; model: string | null; year: number | null; mode: 'specific' | 'universal'; din: string | null } | null;
    stockChoices?: CustomProduct[];
    sharedConfiguration: SharedConfigurationPayload | null;
}>();

const t = (key: string, replacements: Record<string, string | number> = {}) => {
    let value: string | TranslationTree = props.translations;

    for (const segment of key.split('.')) {
        if (typeof value === 'string' || !(segment in value)) {
            return key;
        }

        value = value[segment];
    }

    if (typeof value !== 'string') {
        return key;
    }

    return Object.entries(replacements).reduce(
        (translated, [placeholder, replacement]) =>
            translated.replaceAll(`:${placeholder}`, String(replacement)),
        value,
    );
};

const displayVariantTitle = (title: string | null | undefined) => {
    if (!title) return title ?? null;

    return /^default title$/i.test(title.trim())
        ? t('screen.single_variant')
        : title;
};
const productDetailsAriaLabel = (title: string) => ({
    es: `Ver detalles de ${title}`,
    it: `Vedi i dettagli di ${title}`,
    en: `View details for ${title}`,
})[props.locale];

const truncateStepTitle = (title: string, maximumLength = 38) =>
    title.length > maximumLength
        ? `${title.slice(0, maximumLength - 1).trimEnd()}…`
        : title;

const storefrontUrl = (path: string) => {
    if (isItalianStore.value) return path === '/cart' ? '/configurator?lang=it&cart=1' : path;
    const localePrefix = props.locale === 'es' ? '' : `/${props.locale}`;

    return `https://www.autoradiocanario.com${localePrefix}${path}`;
};

const page = usePage();
const isItalianStore = computed(() => page.props.storeBrand ? page.props.storeBrand === 'italiano' : props.locale === 'it');
const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));
const mobileHeaderOpen = ref(false);
const currentYear = new Date().getFullYear();
const headerCopy = computed(() => ({
    es: {
        announcement: 'CONFIGURADOR DE AUTORRADIOS',
        home: 'Home',
        contact: 'Contactos',
        about: 'Quiénes somos',
        language: 'Español',
    },
    it: {
        announcement: 'Ti diamo il benvenuto nel nostro negozio',
        home: 'Home',
        contact: 'Contattaci',
        about: 'Chi siamo',
        language: 'Italiano',
    },
    en: {
        announcement: 'Welcome to our store',
        home: 'Home',
        contact: 'Contact',
        about: 'About us',
        language: 'English',
    },
})[props.locale]);
const homeUrl = computed(() => isItalianStore.value ? '/' : 'https://www.autoradiocanario.com/');
const brandLogoUrl = computed(() => isItalianStore.value ? '/images/logo-it.png' : '/images/logo.png');
const headerContactUrl = computed(() => isItalianStore.value
    ? `/?form=autoradio&lang=${props.locale}`
    : 'https://www.autoradiocanario.com/policies/contact-information');
const footerContact = computed(() => isItalianStore.value
    ? {
        email: 'info@autoradioitaliano.it',
        phone: '+39 351 434 6911',
        whatsappUrl: 'https://wa.me/393514346911',
    }
    : {
        email: 'Info@AutoRadioCanario.com',
        phone: '+34 694 259 117',
        whatsappUrl: 'https://wa.me/34694259117',
    });
const customQuoteCopy = computed(() => ({
    es: { importUnit: 'Importación por unidad (€)', importTotal: 'Costes de importación', button: 'Presupuesto personalizado', title: 'Presupuesto personalizado', help: 'Añade todos los productos que quieras y crea el presupuesto al terminar.', search: 'Buscar por producto, variante o SKU…', selected: 'Productos añadidos', section: 'Añadido desde el presupuesto personalizado', empty: 'Ningún producto encontrado', add: 'Añadir', added: 'Añadido', remove: 'Quitar', cancel: 'Cancelar', create: 'Crear presupuesto' },
    it: { importUnit: 'Importazione per unità (€)', importTotal: 'Costi di importazione', button: 'Preventivo custom', title: 'Preventivo custom', help: 'Aggiungi tutti i prodotti che vuoi e crea il preventivo quando hai finito.', search: 'Cerca prodotto, variante o SKU…', selected: 'Prodotti aggiunti', section: 'Aggiunto dal preventivo personalizzato', empty: 'Nessun prodotto trovato', add: 'Aggiungi', added: 'Aggiunto', remove: 'Rimuovi', cancel: 'Annulla', create: 'Crea preventivo' },
    en: { importUnit: 'Import cost per unit (€)', importTotal: 'Import costs', button: 'Custom quote', title: 'Custom quote', help: 'Add all the products you need, then create the quote when finished.', search: 'Search by product, variant or SKU…', selected: 'Added products', section: 'Added from the custom quote', empty: 'No products found', add: 'Add', added: 'Added', remove: 'Remove', cancel: 'Cancel', create: 'Create quote' },
})[props.locale]);
const adminDiscountCopy = computed(() => ({
    es: { title: 'Descuento personalizado', help: 'Código y descuento por producto. El importe fijo se aplica una vez por línea. Se excluyen los descuentos automáticos. En Shopify el código debe tener el mismo tipo, valor y los mismos productos permitidos; varios códigos deben poder combinarse.', code: 'Código Shopify', codePlaceholder: 'Ej. CLIENTE10', type: 'Tipo de descuento', percentage: 'Porcentaje', fixed: 'Importe fijo', value: 'Valor', special: 'Descuento especial' },
    it: { title: 'Sconto personalizzato', help: 'Codice e sconto per prodotto. L’importo fisso si applica una volta per riga. Gli sconti automatici vengono esclusi. In Shopify il codice deve avere lo stesso tipo, valore e gli stessi prodotti ammessi; più codici devono essere combinabili.', code: 'Codice Shopify', codePlaceholder: 'Es. CLIENTE10', type: 'Tipo di sconto', percentage: 'Percentuale', fixed: 'Importo fisso', value: 'Valore', special: 'Sconto speciale' },
    en: { title: 'Custom discount', help: 'Code and discount per product. Fixed amounts apply once per line. Automatic discounts are excluded. In Shopify the code must have the same type, value and eligible products; multiple codes must be combinable.', code: 'Shopify code', codePlaceholder: 'E.g. CLIENT10', type: 'Discount type', percentage: 'Percentage', fixed: 'Fixed amount', value: 'Value', special: 'Special discount' },
})[props.locale]);
const paymentMethods = [
    { name: 'American Express', icon: 'americanexpress', color: '016FD0', fallback: 'AMEX' },
    { name: 'Apple Pay', icon: 'applepay', color: '000000', fallback: 'Apple Pay' },
    { name: 'Bancontact', icon: 'bancontact', color: '005498', fallback: 'Bancontact' },
    { name: 'Google Pay', icon: 'googlepay', color: '4285F4', fallback: 'G Pay' },
    { name: 'Klarna', icon: 'klarna', color: 'FFB3C7', fallback: 'Klarna' },
    { name: 'Maestro', icon: 'maestro', color: '009DDD', fallback: 'Maestro' },
    { name: 'Mastercard', icon: 'mastercard', color: 'EB001B', fallback: 'Mastercard' },
    { name: 'PayPal', icon: 'paypal', color: '003087', fallback: 'PayPal' },
    { name: 'Shop Pay', icon: 'shoppay', color: '5A31F4', fallback: 'Shop Pay' },
    { name: 'UnionPay', icon: 'unionpay', color: 'E21836', fallback: 'UnionPay' },
    { name: 'USDC', icon: 'usdc', color: '2775CA', fallback: 'USDC' },
    { name: 'Visa', icon: 'visa', color: '1A1F71', fallback: 'VISA' },
];

const changeHeaderLanguage = (event: Event) => {
    const locale = (event.target as HTMLSelectElement).value;
    const url = new URL(window.location.href);
    url.searchParams.set('lang', locale);
    window.location.href = url.toString();
};

const vehicleFieldValues = (value: string | null | undefined): string[] => {
    if (!value) {
        return [];
    }

    return [...new Set(
        value
            .split('|')
            .map((part) => part.trim())
            .filter(Boolean),
    )];
};

const vehicleBrands = vehicleFieldValues;

const indexedVehicleModel = (value: string): { brandIndex: number | null; model: string } => {
    const match = value.match(/^\s*(\d+)\s*[:：]\s*(.+?)\s*$/u);

    return match
        ? { brandIndex: Number(match[1]) - 1, model: match[2].trim() }
        : { brandIndex: null, model: value.replace(/^\s*\d+\s*[:：]\s*/u, '').trim() };
};

const vehicleBrandModelEntries = (
    brandList: string | null | undefined,
    modelList: string | null | undefined,
): Array<{ brand: string; model: string }> => {
    const availableBrands = vehicleBrands(brandList);

    return vehicleFieldValues(modelList).flatMap((modelValue) => {
        const { brandIndex, model } = indexedVehicleModel(modelValue);
        if (brandIndex !== null) {
            const brand = availableBrands[brandIndex];

            return brand && model ? [{ brand, model }] : [];
        }

        return model ? availableBrands.map((brand) => ({ brand, model })) : [];
    });
};

const pickerModelName = (brand: string | null, model: string) =>
    brand?.trim().toUpperCase() === 'TOYOTA' && /^land[\s-]*cruiser\b/i.test(model.trim())
        ? 'Land Cruiser'
        : modelName(model);

const sameVehicleModel = (a: string | null, b: string | null, brand: string | null) =>
    a === b || (a !== null && b !== null && pickerModelName(brand, a) === pickerModelName(brand, b));

const supportsVehicleCombination = (
    brandList: string | null | undefined,
    modelList: string | null | undefined,
    selectedBrand: string | null,
    selectedModel: string | null,
) => selectedBrand === null || selectedModel === null || vehicleBrandModelEntries(brandList, modelList)
    .some((entry) => entry.brand === selectedBrand && sameVehicleModel(entry.model, selectedModel, entry.brand));

const supportsVehicleBrand = (
    brandList: string | null | undefined,
    selectedBrand: string | null,
) => selectedBrand === null || vehicleBrands(brandList).includes(selectedBrand);

const compatibilityEntries = computed(() => [
    ...props.vehicleCompatibility.flatMap((vehicle) =>
        vehicleBrandModelEntries(vehicle.brand, vehicle.model).map(({ brand, model }) => ({
            brand,
            model,
            yearFrom: vehicle.yearFrom,
            yearTo: vehicle.yearTo,
        })),
    ),
]);

const brands = computed(() => [
    ...new Set(compatibilityEntries.value.map((entry) => entry.brand).filter((brand) => brand && brand.trim().toUpperCase() !== 'MAN')),
].sort((first, second) => first.localeCompare(second, props.locale, { sensitivity: 'base' })));

const resolveAvailableBrand = (value: string | null | undefined): string | null => {
    const normalized = value?.trim().toLocaleLowerCase();
    if (!normalized) return null;

    return brands.value.find((brand) => brand.toLocaleLowerCase() === normalized) ?? null;
};

const selectedBrand = ref<string | null>(null);
const selectedModel = ref<string | null>(null);
const selectedYear = ref<number | null>(null);
const specificScreens = ref<Vehicle[]>([...(props.vehicles ?? [])]);
const specificScreenCache = new Map<string, Vehicle[]>();
const specificScreensLoading = ref(false);
let specificScreenRequest = 0;
const loadSpecificScreens = async (brand: string, model: string, year: number) => {
    const key = `${brand}|${model}|${year}`;
    const cached = specificScreenCache.get(key);
    if (cached) {
        specificScreens.value = cached;
        return;
    }

    const requestId = ++specificScreenRequest;
    specificScreensLoading.value = true;
    try {
        const query = new URLSearchParams({ brand, model, year: String(year) });
        const response = await fetch(`/configurator/catalog/specific-screens?${query}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Unable to load compatible screens.');
        const payload = await response.json();
        const products = Array.isArray(payload.products) ? payload.products : [];
        specificScreenCache.set(key, products);
        if (requestId === specificScreenRequest) specificScreens.value = products;
    } catch {
        if (requestId === specificScreenRequest) specificScreens.value = [];
    } finally {
        if (requestId === specificScreenRequest) specificScreensLoading.value = false;
    }
};
const universalScreens = ref<Vehicle[]>([...(props.universalScreens ?? [])]);
const universalScreenCache = new Map<UniversalDin, Vehicle[]>();
const universalScreensLoading = ref(false);
const loadUniversalScreens = async (din: UniversalDin) => {
    const cached = universalScreenCache.get(din);
    if (cached) {
        universalScreens.value = cached;
        return;
    }

    universalScreensLoading.value = true;
    try {
        const response = await fetch(`/configurator/catalog/universal-screens?din=${encodeURIComponent(din)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Unable to load universal screens.');
        const payload = await response.json();
        const products = Array.isArray(payload.products) ? payload.products : [];
        universalScreenCache.set(din, products);
        universalScreens.value = products;
    } catch {
        universalScreens.value = [];
    } finally {
        universalScreensLoading.value = false;
    }
};
type ConfiguratorMode = 'specific' | 'universal';
const configuratorMode = ref<ConfiguratorMode | null>(null);
type UniversalDin = '1DIN' | '2DIN';
const universalDinOptions: UniversalDin[] = ['1DIN', '2DIN'];
const selectedUniversalDin = ref<UniversalDin | null>(null);
const isSpecificMode = computed(() => configuratorMode.value === 'specific');
const isUniversalMode = computed(() => configuratorMode.value === 'universal');
const cameraOptions = ref<SimpleOption[]>([...(props.cameraOptions ?? [])]);
const cameraCache = new Map<string, SimpleOption[]>();
const camerasLoading = ref(false);
const loadCameras = async () => {
    const mode = configuratorMode.value ?? 'specific';
    const key = [mode, selectedBrand.value, selectedModel.value, selectedYear.value].join('|');
    const cached = cameraCache.get(key);
    if (cached) {
        cameraOptions.value = cached;
        return;
    }

    camerasLoading.value = true;
    try {
        const query = new URLSearchParams({ mode });
        if (mode === 'specific' && selectedBrand.value && selectedModel.value && selectedYear.value !== null) {
            query.set('brand', selectedBrand.value);
            query.set('model', selectedModel.value);
            query.set('year', String(selectedYear.value));
        }
        const response = await fetch(`/configurator/catalog/cameras?${query}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Unable to load cameras.');
        const payload = await response.json();
        const products = Array.isArray(payload.products) ? payload.products : [];
        cameraCache.set(key, products);
        cameraOptions.value = products;
    } catch {
        cameraOptions.value = [];
    } finally {
        camerasLoading.value = false;
    }
};
const speakerOptions = ref<SpeakerOption[]>([...(props.speakerOptions ?? [])]);
const speakersLoading = ref(false);
let speakersLoaded = speakerOptions.value.length > 0;
const loadSpeakers = async () => {
    if (speakersLoaded || speakersLoading.value) return;

    speakersLoading.value = true;
    try {
        const response = await fetch('/configurator/catalog/speakers', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Unable to load speakers.');
        const payload = await response.json();
        speakerOptions.value = Array.isArray(payload.products) ? payload.products : [];
        speakersLoaded = true;
    } catch {
        speakersLoaded = false;
    } finally {
        speakersLoading.value = false;
    }
};
const displayVehicleModel = (model: string | null | undefined) => {
    if (!model) return '';

    if (props.locale === 'it') {
        return model.replace(/\bClase\s+([A-Z])\b/giu, 'Classe $1');
    }

    if (props.locale === 'en') {
        return model
            .replace(/\bClase\s+([A-Z])\b/giu, '$1-Class')
            .replace(/\bSerie\s+(\d+(?:\s*\/\s*\d+)*)\b/giu, '$1 Series');
    }

    return model;
};
const vehicleStepTitle = computed(() => {
    if (selectedBrand.value === null) {
        return t('steps.vehicle');
    }

    const normalizedBrand = selectedBrand.value
        .split(/\s+/)
        .map((word) => {
            if (/^[A-Z0-9-]+$/.test(word) && word.length <= 3) return word;

            return word.charAt(0).toLocaleUpperCase(props.locale)
                + word.slice(1).toLocaleLowerCase(props.locale);
        })
        .join(' ');

    return [normalizedBrand, displayVehicleModel(selectedModel.value), selectedYear.value]
        .filter((value) => value !== null && value !== '')
        .join(' ');
});
const screenStepButton = ref<HTMLButtonElement | null>(null);
const modelSelectionSection = ref<HTMLElement | null>(null);

const handleVehicleYearChange = async (event: Event) => {
    const value = (event.target as HTMLSelectElement).value;
    handleMissingVehicleOption('year', event);
    if (value === missingYearOption || value === '') return;

    await nextTick();
    window.requestAnimationFrame(() => {
        modelSelectionSection.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
};

const selectVehicleModel = async (model: string, focusScreenButton = false) => {
    if (sameVehicleModel(selectedModel.value, model, selectedBrand.value)) {
        selectedModel.value = null;
        selectedScreenVariantIds.value = [];
        selectedCameraKeys.value = [];
        selectedCameraVariantIds.value = {};
        selectedSpeakerCategory.value = '';
        selectedSpeakerSizeByCategory.value = {};
        selectedSpeakerKeys.value = [];
        selectedCustomProductKeys.value = [];
        selectedInstallationKey.value = null;
        selectedServiceZone.value = null;
        selectedPrecheckMethod.value = null;
        installationRequested.value = false;
        postalCode.value = '';
        checkedPostalCode.value = null;
        resolvedInstallationArea.value = null;
        postalCodeError.value = null;
        checkoutConsentAccepted.value = false;
        openSteps.value = ['vehicle'];
        await nextTick();
        window.requestAnimationFrame(() => {
            modelSelectionSection.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
        return;
    }

    selectedModel.value = model;
    if (selectedBrand.value !== null && selectedYear.value !== null) {
        await loadSpecificScreens(selectedBrand.value, model, selectedYear.value);
    }
    if (openSteps.value.includes('camera') || openSteps.value.includes('dashcam')) await loadCameras();
    openSteps.value = [
        ...openSteps.value.filter((step) => step !== 'vehicle' && step !== 'screen'),
        'screen',
    ];
    await nextTick();

    window.requestAnimationFrame(() => {
        if (focusScreenButton) {
            screenStepButton.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }

        const firstScreen = displayedScreenVehicles.value[0];
        const target = firstScreen
            ? document.getElementById(`screen-product-${firstScreen.id}`)
            : document.getElementById('screen-alternative-message');

        target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
};
const mobileVehiclePicker = ref<InstanceType<typeof MobileVehiclePicker> | null>(null);
const mobileVehicleViewport = ref(typeof window === 'undefined' || window.innerWidth < 1024);
const updateVehicleViewport = () => { mobileVehicleViewport.value = window.innerWidth < 1024; };
const mobileVehicleEntries = computed(() => compatibilityEntries.value.map(entry => ({
    ...entry, model: pickerModelName(entry.brand, indexedVehicleModel(entry.model).model),
})).filter(entry => entry.model));
const openVehicleSelection = () => {
    mobileVehiclePicker.value?.open();
};
const completeMobileVehicle = async (vehicle: { brand: string | null; model: string | null; year: number | null }) => {
    if (!vehicle.brand || !vehicle.model || vehicle.year === null) return;
    if (selectedBrand.value === vehicle.brand && sameVehicleModel(selectedModel.value, vehicle.model, vehicle.brand) && selectedYear.value === vehicle.year) {
        openSteps.value = [...openSteps.value.filter(step => step !== 'vehicle' && step !== 'screen'), 'screen'];
        await nextTick();
        window.requestAnimationFrame(() => screenStepButton.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        return;
    }
    // Let the existing desktop dependency watchers settle before applying the model.
    selectedBrand.value = vehicle.brand;
    await nextTick();
    selectedYear.value = vehicle.year;
    await nextTick();
    selectedModel.value = null;
    await selectVehicleModel(vehicle.model, true);
};
const missingMobileVehicle = (vehicle: { brand: string | null; model: string | null; year: number | null }) => {
    missingVehicleForm.value.brand = vehicle.brand ?? '';
    missingVehicleForm.value.model = vehicle.model ?? '';
    missingVehicleForm.value.year = vehicle.year === null ? '' : String(vehicle.year);
    openMissingVehicleForm();
};
const customerBudget = ref('');
const selectedScreenVariantIds = ref<number[]>([]);
const selectedCameraKeys = ref<string[]>([]);
const selectedCameraVariantIds = ref<Record<string, number>>({});
const selectedSpeakerCategory = ref<string>('');
const selectedSpeakerSizeByCategory = ref<Record<string, string>>({});
const selectedSpeakerKeys = ref<string[]>([]);
const selectedInstallationKey = ref<string | null>(null);
const showCustomQuoteModal = ref(false);
const customProductSearch = ref('');
const productDiscounts = ref<Record<string, { code: string; kind: 'percentage' | 'fixed'; value: string }>>({});
const quoteDiscountCode = ref('');
const quoteDiscountType = ref<'percentage' | 'fixed'>('percentage');
const quoteDiscountValue = ref('');
const customImportCosts = ref<Record<string, number>>({}); // Legacy saved quotes only.
const customImportAmount = ref(0);
const normalizeImportAmount = (value: unknown) => {
    const amount = Number(String(value ?? 0).replace(',', '.'));
    return Number.isFinite(amount) ? Math.round(Math.min(999999.99, Math.max(0, amount)) * 100) / 100 : 0;
};
const setCustomImportAmount = (event: Event) => {
    const input = event.target as HTMLInputElement;
    customImportAmount.value = normalizeImportAmount(input.value);
    input.value = String(customImportAmount.value);
};
const restoreImportAmount = (value: unknown) => {
    customImportAmount.value = normalizeImportAmount(value ?? selectedCustomProductKeys.value.reduce(
        (sum, key) => sum + (customImportCosts.value[key] ?? 0) * cartQuantity(`custom:${key}`), 0,
    ));
    customImportCosts.value = {};
};
const customImportTotal = computed(() => selectedCustomProductKeys.value.length ? customImportAmount.value : 0);
const selectedCustomProductKeys = ref<string[]>([]);
const quoteAdditionalInclude = ref('');
const customQuoteActive = computed(() => showCustomQuoteModal.value || selectedCustomProductKeys.value.length > 0);
const customProducts = ref<CustomProduct[]>([...(props.customProducts ?? [])]);
const customProductsLoaded = ref(customProducts.value.length > 0);
const customProductsLoading = ref(false);
const promotionRadioId = ref<number | null>(props.stockSelection?.category === 'screen' ? props.stockSelection.id : null);
const stockChoiceKey = ref(props.stockChoices?.find((choice) => choice.variantId === props.stockSelection?.variantId)?.key ?? props.stockChoices?.[0]?.key ?? '');
const stockChoice = computed(() => props.stockChoices?.find((product) => product.key === stockChoiceKey.value));
const stockNeedsChoices = computed(() => props.stockSelection?.category === 'accessory'
    || (props.stockSelection?.category === 'screen' && props.stockSelection.mode === 'universal' && !props.stockSelection.din));
const addStockChoice = () => {
    if (!stockChoice.value) return;
    if (!customProducts.value.some((product) => product.key === stockChoice.value!.key)) customProducts.value.push(stockChoice.value);
    if (!selectedCustomProductKeys.value.includes(stockChoice.value.key)) selectedCustomProductKeys.value.push(stockChoice.value.key);
    showCart.value = true;
};
const selectedCustomProducts = computed(() =>
    customProducts.value.filter((product) => selectedCustomProductKeys.value.includes(product.key)),
);
const customScreenProducts = computed(() => selectedCustomProducts.value.filter((product) => product.category === 'screen'));
const customCameraProducts = computed(() => selectedCustomProducts.value.filter((product) => product.category === 'camera'));
const customSpeakerProducts = computed(() => selectedCustomProducts.value.filter((product) => product.category === 'speaker'));
const filteredCustomProducts = computed(() => {
    const search = customProductSearch.value.trim().toLocaleLowerCase();

    if (!search) return customProducts.value;

    return customProducts.value.filter((product) =>
        [product.title, product.variantTitle, product.sku, product.category]
            .filter(Boolean)
            .some((value) => String(value).toLocaleLowerCase().includes(search)),
    );
});
const toggleCustomProduct = (key: string) => {
    if (selectedCustomProductKeys.value.includes(key)) {
        selectedCustomProductKeys.value = selectedCustomProductKeys.value.filter((selectedKey) => selectedKey !== key);
        const { [key]: removedImportCost, ...remainingImportCosts } = customImportCosts.value;
        const { [`custom:${key}`]: removedQuantity, ...remainingQuantities } = cartQuantities.value;
        customImportCosts.value = remainingImportCosts;
        cartQuantities.value = remainingQuantities;
        if (!selectedCustomProductKeys.value.length) customImportAmount.value = 0;
        return;
    }

    selectedCustomProductKeys.value = [...selectedCustomProductKeys.value, key];
};
const loadCustomProducts = async () => {
    if (customProductsLoaded.value || customProductsLoading.value) return;

    customProductsLoading.value = true;
    try {
        const response = await fetch('/configurator/catalog/custom-products', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Unable to load products.');
        const payload = await response.json();
        customProducts.value = Array.isArray(payload.products) ? payload.products : [];
        customProductsLoaded.value = true;
    } catch {
        customProductsLoaded.value = false;
    } finally {
        customProductsLoading.value = false;
    }
};
const startCustomQuote = async () => {
    quoteAdditionalInclude.value = '';
    selectedBrand.value = null;
    selectedModel.value = null;
    selectedYear.value = null;
    selectedScreenVariantIds.value = [];
    selectedCameraKeys.value = [];
    selectedSpeakerKeys.value = [];
    selectedInstallationKey.value = null;
    selectedPrecheckMethod.value = null;
    openSteps.value = openSteps.value.filter((step) => step !== 'vehicle');
    showCustomQuoteModal.value = true;
    await loadCustomProducts();
};
const completeCustomQuote = () => {
    showCustomQuoteModal.value = false;
    if (selectedCustomProductKeys.value.length > 0) {
        const customSteps = [
            customScreenProducts.value.length ? 'screen' : null,
            customCameraProducts.value.length ? 'camera' : null,
            customSpeakerProducts.value.length ? 'speaker' : null,
        ].filter((step): step is string => step !== null);
        openSteps.value = [...new Set([...openSteps.value, ...customSteps])];
        openQuoteModal();
    }
};
const installationRequested = ref(false);
const openSteps = ref<string[]>([]);
watch(customQuoteActive, (active, wasActive) => {
    if (wasActive && !active && isSpecificMode.value && !openSteps.value.includes('vehicle')) {
        openSteps.value = ['vehicle', ...openSteps.value];
    }
});
const modeSensitiveSelectionCount = computed(() => {
    const specificCameraCount = selectedCameraKeys.value.filter((key) =>
        !cameraOptions.value.find((option) => option.key === key)?.isStandard && !cameraOptions.value.find((option) => option.key === key)?.isDashcam,
    ).length;

    return selectedScreenVariantIds.value.length + specificCameraCount;
});
const setConfiguratorMode = async (mode: ConfiguratorMode) => {
    if (configuratorMode.value === mode) return;

    if (
        configuratorMode.value !== null
        && mode !== 'universal'
        && modeSensitiveSelectionCount.value > 0
        && !window.confirm(t('mode.change_confirmation'))
    ) {
        return;
    }

    selectedScreenVariantIds.value = [];
    selectedDashboardVariants.value = {};
    selectedCameraKeys.value = selectedCameraKeys.value.filter((key) =>
        cameraOptions.value.find((option) => option.key === key)?.isStandard || cameraOptions.value.find((option) => option.key === key)?.isDashcam,
    );
    selectedInstallationKey.value = null;
    selectedPrecheckMethod.value = null;
    installationRequested.value = false;
    checkoutConsentAccepted.value = false;
    selectedUniversalDin.value = null;
    variantPickerVehicle.value = null;
    showCart.value = false;
    configuratorMode.value = mode;
    openSteps.value = mode === 'specific' ? ['vehicle'] : ['screen'];

    await nextTick();
    window.requestAnimationFrame(() => {
        document.getElementById(mode === 'specific' ? 'vehicle-brand' : 'screen-step-content')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
};
const selectUniversalDin = async (din: UniversalDin) => {
    if (selectedUniversalDin.value === din) return;

    if (selectedScreenVariantIds.value.length > 0 && !window.confirm(t('mode.din_change_confirmation'))) {
        return;
    }

    selectedScreenVariantIds.value = [];
    selectedDashboardVariants.value = {};
    selectedInstallationKey.value = null;
    selectedPrecheckMethod.value = null;
    installationRequested.value = false;
    checkoutConsentAccepted.value = false;
    selectedUniversalDin.value = din;
    await loadUniversalScreens(din);
};
const toggleStep = (step: string) => {
    openSteps.value = openSteps.value.includes(step)
        ? openSteps.value.filter((openStep) => openStep !== step)
        : [...openSteps.value, step];
};
const centerConfiguratorTarget = async (targetId: string, focus = false, block: ScrollLogicalPosition = 'center') => {
    await nextTick();
    window.requestAnimationFrame(() => {
        const target = document.getElementById(targetId);
        if (focus) target?.focus({ preventScroll: true });
        target?.scrollIntoView({ behavior: 'smooth', block });
    });
};
const goToFullQuote = async () => {
    await centerConfiguratorTarget('full-quote-summary');
};
const goToPrecheckStep = async () => {
    installationRequested.value = true;
    if (!openSteps.value.includes('installation')) {
        openSteps.value = [...openSteps.value, 'installation'];
    }
    await centerConfiguratorTarget('installation-precheck-step');
};
const toggleStepAndCenter = async (step: string, targetId: string, focus = false, block: ScrollLogicalPosition = 'center') => {
    const isOpening = !openSteps.value.includes(step);
    toggleStep(step);
    if (isOpening && (step === 'camera' || step === 'dashcam') && (isUniversalMode.value || isSpecificMode.value)) await loadCameras();
    if (isOpening && step === 'speaker' && (isUniversalMode.value || isSpecificMode.value)) await loadSpeakers();
    if (isOpening) await centerConfiguratorTarget(targetId, focus, block);
};
const stepHasSelections = (step: string) => {
    switch (step) {
        case 'vehicle':
            return selectedBrand.value !== null
                || selectedYear.value !== null
                || selectedModel.value !== null;
        case 'screen':
            return selectedScreenVariantIds.value.length > 0 || customScreenProducts.value.length > 0;
        case 'dashcam':
            return selectedCameras.value.some((camera) => camera.isDashcam);
        case 'camera':
            return selectedCameras.value.some((camera) => !camera.isDashcam) || customCameraProducts.value.length > 0;
        case 'speaker':
            return selectedSpeakerKeys.value.length > 0 || customSpeakerProducts.value.length > 0;
        case 'installation':
            return selectedInstallationKey.value !== null;
        default:
            return false;
    }
};
const mainStepButtonClass = (step: string) => [
    'relative mx-auto block w-64 max-w-full overflow-visible rounded-lg border-2 py-4 pl-5 pr-16 text-base font-semibold uppercase tracking-wide transition',
    stepHasSelections(step)
        ? 'border-black bg-amber-400 text-black ring-2 ring-amber-400 hover:bg-amber-300'
        : 'border-amber-400 bg-transparent text-amber-400 hover:border-black hover:bg-amber-400 hover:text-black hover:ring-2 hover:ring-amber-400',
];
const stepContextLabel = (step: 'vehicle' | 'screen' | 'camera' | 'speaker' | 'installation') => {
    const labels = {
        es: { vehicle: 'Coche', screen: 'Pantalla', camera: 'Cámara', speaker: 'Altavoz', installation: 'Instalación' },
        it: { vehicle: 'Auto', screen: 'Schermo', camera: 'Camera', speaker: 'Altoparlante', installation: 'Installazione' },
        en: { vehicle: 'Car', screen: 'Screen', camera: 'Camera', speaker: 'Speaker', installation: 'Installation' },
    };

    return labels[props.locale]?.[step] ?? labels.es[step];
};
const showMissingVehicleForm = ref(false);
const missingVehicleSending = ref(false);
const missingVehicleSent = ref(false);
const missingVehicleError = ref('');
const quoteTotals = ref<HTMLElement | null>(null);
const checkoutConsentSection = ref<HTMLElement | null>(null);
const cartCheckoutConsentSection = ref<HTMLElement | null>(null);
const mobileQuoteTotals = ref<HTMLElement | null>(null);
const quotePanel = ref<HTMLElement | null>(null);
const quoteSummaryScroll = ref<HTMLElement | null>(null);
const showMobileQuoteTotals = ref(false);
let quoteTotalsObserver: IntersectionObserver | null = null;
const updateMobileQuoteTotals = () => {
    if (!hasSelectedProducts.value || !checkoutConsentSection.value || !mobileQuoteTotals.value || window.innerWidth >= 1024) {
        showMobileQuoteTotals.value = false;
        return;
    }

    const viewportHeight = window.visualViewport?.height ?? document.documentElement.clientHeight;
    const consentRect = checkoutConsentSection.value.getBoundingClientRect();

    // Keep the compact total visible through the quote and hide it when the
    // service-conditions consent reaches the viewport. Keep it hidden below it.
    showMobileQuoteTotals.value = consentRect.top >= viewportHeight;
};
const observeQuoteTotals = async () => {
    await nextTick();
    quoteTotalsObserver?.disconnect();
    quoteTotalsObserver = null;

    if (!checkoutConsentSection.value || typeof IntersectionObserver === 'undefined') {
        updateMobileQuoteTotals();
        return;
    }

    quoteTotalsObserver = new IntersectionObserver(
        () => updateMobileQuoteTotals(),
        { root: null, threshold: [0, 0.01] },
    );
    quoteTotalsObserver.observe(checkoutConsentSection.value);
    updateMobileQuoteTotals();
};
const missingVehicleForm = ref({ first_name: '', last_name: '', email: '', phone: '', province: '', brand: '', model: '', year: '', comment: '', photo: null as File | null });
type MissingVehicleField = 'first_name' | 'last_name' | 'email' | 'phone' | 'province' | 'brand' | 'model' | 'year' | 'comment' | 'photo';
const missingVehicleFieldErrors = ref<Partial<Record<MissingVehicleField, boolean>>>({});
const missingVehicleFields: MissingVehicleField[] = ['first_name', 'last_name', 'email', 'phone', 'province', 'brand', 'model', 'year', 'comment', 'photo'];
const missingVehiclePhotoMaxBytes = 2 * 1024 * 1024;

const clearMissingVehicleFieldError = (field: MissingVehicleField) => {
    delete missingVehicleFieldErrors.value[field];
};

const selectMissingVehiclePhoto = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const photo = input.files?.[0] ?? null;
    clearMissingVehicleFieldError('photo');
    missingVehicleError.value = '';

    if (photo && photo.size > missingVehiclePhotoMaxBytes) {
        missingVehicleForm.value.photo = null;
        missingVehicleFieldErrors.value.photo = true;
        missingVehicleError.value = 'La foto supera el límite máximo de 2 MB.';
        input.value = '';
        return;
    }

    missingVehicleForm.value.photo = photo;
};

const openMissingVehicleForm = () => {
    missingVehicleSent.value = false;
    missingVehicleError.value = '';
    missingVehicleFieldErrors.value = {};
    showMissingVehicleForm.value = true;
};

const missingBrandOption = '__missing_brand__';
const missingYearOption = '__missing_year__';

const handleMissingVehicleOption = (field: 'brand' | 'year', event: Event) => {
    const value = (event.target as HTMLSelectElement).value;
    if (value !== (field === 'brand' ? missingBrandOption : missingYearOption)) return;

    if (field === 'brand') {
        selectedBrand.value = null;
    } else {
        selectedYear.value = null;
        missingVehicleForm.value.brand = selectedBrand.value ?? '';
    }

    openMissingVehicleForm();
};

const handleVehicleBrandChange = async (event?: Event) => {
    const value = event ? (event.target as HTMLSelectElement).value : (selectedBrand.value ?? '');
    if (event) handleMissingVehicleOption('brand', event);
    if (value === missingBrandOption || value === '') return;

    await centerConfiguratorTarget('vehicle-year', true);
};

const openMissingModelForm = () => {
    missingVehicleForm.value.brand = selectedBrand.value ?? '';
    missingVehicleForm.value.year = selectedYear.value === null ? '' : String(selectedYear.value);
    missingVehicleForm.value.model = '';
    openMissingVehicleForm();
};

const openMissingScreenForm = () => {
    missingVehicleForm.value.brand = selectedBrand.value ?? '';
    missingVehicleForm.value.model = selectedModel.value ?? '';
    missingVehicleForm.value.year = selectedYear.value === null ? '' : String(selectedYear.value);
    openMissingVehicleForm();
};

const submitMissingVehicleForm = async () => {
    const requiredFields = ['first_name', 'last_name', 'email', 'phone', 'province', 'brand', 'model', 'year'] as const;
    const fieldErrors: Partial<Record<MissingVehicleField, boolean>> = {};
    requiredFields.forEach((field) => {
        if (!String(missingVehicleForm.value[field]).trim()) fieldErrors[field] = true;
    });
    if (missingVehicleForm.value.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(missingVehicleForm.value.email)) {
        fieldErrors.email = true;
    }
    const year = Number(missingVehicleForm.value.year);
    if (missingVehicleForm.value.year && (!Number.isInteger(year) || year < 1900 || year > 2100)) {
        fieldErrors.year = true;
    }
    const maximumLengths: Partial<Record<MissingVehicleField, number>> = {
        first_name: 100,
        last_name: 100,
        email: 255,
        phone: 50,
        province: 100,
        brand: 100,
        model: 255,
        comment: 5000,
    };
    Object.entries(maximumLengths).forEach(([field, maximum]) => {
        if (String(missingVehicleForm.value[field as keyof typeof missingVehicleForm.value] ?? '').length > maximum) {
            fieldErrors[field as MissingVehicleField] = true;
        }
    });
    if (missingVehicleForm.value.photo && missingVehicleForm.value.photo.size > missingVehiclePhotoMaxBytes) {
        fieldErrors.photo = true;
    }
    missingVehicleFieldErrors.value = fieldErrors;
    if (Object.keys(fieldErrors).length > 0) {
        missingVehicleError.value = fieldErrors.photo
            ? 'La foto supera el límite máximo de 2 MB.'
            : 'Revisa los campos marcados en rojo: uno o más valores no son válidos o son demasiado largos.';
        return;
    }
    missingVehicleSending.value = true;
    missingVehicleError.value = '';
    const payload = new FormData();
    Object.entries(missingVehicleForm.value).forEach(([key, value]) => {
        if (value) payload.append(key, value as string | Blob);
    });
    try {
        const response = await fetch('/configurator/missing-vehicle', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '' },
            body: payload,
        });
        if (!response.ok) {
            const errorBody = await response.json().catch(() => ({}));
            if (errorBody.errors && typeof errorBody.errors === 'object') {
                const serverFieldErrors: Partial<Record<MissingVehicleField, boolean>> = {};
                missingVehicleFields.forEach((field) => {
                    if (field in errorBody.errors) serverFieldErrors[field] = true;
                });
                if (Object.keys(serverFieldErrors).length > 0) {
                    missingVehicleFieldErrors.value = serverFieldErrors;
                    const firstError = Object.values(errorBody.errors).flat().find((message) => typeof message === 'string');
                    missingVehicleError.value = typeof firstError === 'string'
                        ? firstError
                        : 'Revisa los campos marcados en rojo.';
                    return;
                }
            }
            throw new Error(errorBody.message || `HTTP ${response.status}`);
        }
        missingVehicleSent.value = true;
    } catch (error) {
        missingVehicleError.value = error instanceof Error && error.message !== 'send' ? error.message : t('vehicle.form_error');
    } finally {
        missingVehicleSending.value = false;
    }
};
const selectedPrecheckMethod = ref<'self' | 'installer' | null>(null);
type ServiceZoneKey = 'north' | 'capital' | 'south' | 'tenerife' | 'fuerteventura' | 'lanzarote' | 'madrid' | 'barcelona' | 'malaga' | 'murcia' | 'configured';
const serviceZoneKeys: ServiceZoneKey[] = ['north', 'capital', 'south', 'tenerife', 'fuerteventura', 'lanzarote', 'madrid', 'barcelona', 'malaga', 'murcia', 'configured'];
const selectedServiceZone = ref<ServiceZoneKey | null>(null);
const postalCode = ref('');
const checkedPostalCode = ref<string | null>(null);
const postalCodeError = ref<string | null>(null);
const resolvedInstallationArea = ref<{
    name: string;
    installerAddress?: string | null;
    installerPhone?: string | null;
    productHandles: string[];
    productPrices?: Record<string, number>;
    productTitles?: Record<string, string>;
} | null>(null);

const models = computed(() => {
    if (selectedBrand.value === null || selectedYear.value === null) {
        return [];
    }

    const brand = selectedBrand.value;
    const year = selectedYear.value;

    return [
        ...new Set(
            compatibilityEntries.value
                .filter((entry) => {
                    if (entry.brand !== brand) {
                        return false;
                    }

                    return (
                        entry.yearFrom !== null &&
                        entry.yearTo !== null &&
                        year >= entry.yearFrom &&
                        year <= entry.yearTo
                    );
                })
                .map((entry) => pickerModelName(entry.brand, indexedVehicleModel(entry.model).model))
                .filter(Boolean),
        ),
    ].sort((first, second) => first.localeCompare(second, props.locale, {
        sensitivity: 'base',
        numeric: true,
    }));
});

const brandVehicles = computed(() =>
    specificScreens.value.filter((vehicle) =>
        supportsVehicleBrand(vehicle.brand, selectedBrand.value),
    ),
);

const matchingVehicles = computed(() =>
    brandVehicles.value.filter(
        (vehicle) => supportsVehicleCombination(
            vehicle.brand,
            vehicle.model,
            selectedBrand.value,
            selectedModel.value,
        ),
    ),
);

const availableYears = computed(() => {
    const years = new Set<number>();
    compatibilityEntries.value
        .filter((entry) => entry.brand === selectedBrand.value)
        .forEach((entry) => {
        const from = entry.yearFrom;
        const to = entry.yearTo;

        if (from === null || to === null) {
            return;
        }

        for (let year = from; year <= to; year += 1) {
            years.add(year);
        }
        });

    return [...years].sort((a, b) => a - b);
});

const compatibleVehicles = computed(() => {
    if (selectedYear.value === null || selectedModel.value === null) {
        return [];
    }

    return matchingVehicles.value.filter((vehicle) => {
            // Exclude products that are actually cameras, without rejecting screens
            // whose title or handle mentions an included rear/360° camera.
            if (/^\s*(?:c[aá]mara|camera|telecamera)\b/i.test(vehicle.title)) {
                return false;
            }
            if (vehicle.yearFrom === null || vehicle.yearTo === null) {
                return false;
            }

            return (
                selectedYear.value! >= vehicle.yearFrom &&
                selectedYear.value! <= vehicle.yearTo
            );
        });
});

const toggleScreenStep = async () => {
    const isOpening = !openSteps.value.includes('screen');
    toggleStep('screen');

    if (isOpening) {
        await centerConfiguratorTarget(
            displayedScreenOptionCount.value > 0
                ? 'screen-availability-message'
                : 'screen-alternative-message',
        );
    }
};

const selectedCompatibilityEntry = computed(() => {
    if (
        selectedBrand.value === null ||
        selectedModel.value === null ||
        selectedYear.value === null
    ) {
        return null;
    }

    return (
        compatibilityEntries.value.find(
            (entry) =>
                entry.brand === selectedBrand.value &&
                sameVehicleModel(entry.model, selectedModel.value, entry.brand) &&
                entry.yearFrom !== null &&
                entry.yearTo !== null &&
                selectedYear.value! >= entry.yearFrom &&
                selectedYear.value! <= entry.yearTo,
        ) ?? null
    );
});

const selectedVehicle = computed(
    () =>
        selectableScreenVehicles.value.find((vehicle) =>
            vehicle.variants.some(
                (variant) => screenVariantChoices(variant).some((choice) =>
                    selectedScreenVariantIds.value.includes(choice.id),
                ),
            ),
        ) ?? null,
);

const selectedScreens = computed(() =>
    selectableScreenVehicles.value.flatMap((vehicle) =>
        vehicle.variants.flatMap((variant) =>
            screenVariantChoices(variant).filter((choice) =>
                selectedScreenVariantIds.value.includes(choice.id),
            ),
        ),
    ),
);
const selectedScreenVariantTitles = computed(() => [
    ...new Set(
        [
            ...selectedScreens.value.map((screen) =>
                [displayVariantTitle(screen.title), screen.color].filter(Boolean).join(' / '),
            ),
            ...customScreenProducts.value.map((product) => truncateStepTitle(product.title)),
        ],
    ),
]);

const variantPickerVehicle = ref<Vehicle | null>(null);
const cameraVariantPicker = ref<SimpleOption | null>(null);
const showCart = ref(false);
const cartScroll = ref<HTMLElement | null>(null);
const showCartScrollHint = ref(false);
const cartScrollHint = computed(() => ({
    es: 'Desliza para ver el resumen ↓',
    it: 'Scorri per vedere il riepilogo ↓',
    en: 'Scroll to see the summary ↓',
})[props.locale]);
const cartQuantities = ref<Record<string, number>>({});
const funnelCopy = computed(() => ({
    es: { choose: 'Elige las variantes', add: 'Añadir al carrito', remove: 'Eliminar del carrito', selected: 'Variantes elegidas', change: 'Cambiar variantes', cart: 'Ver carrito', cartTitle: 'Tu carrito', empty: 'Tu carrito está vacío', quantity: 'Cantidad', back: 'Volver al configurador' },
    it: { choose: 'Scegli le varianti', add: 'Aggiungi al carrello', remove: 'Elimina dal carrello', selected: 'Varianti scelte', change: 'Cambia varianti', cart: 'Vedi carrello', cartTitle: 'Il tuo carrello', empty: 'Il carrello è vuoto', quantity: 'Quantità', back: 'Torna al configuratore' },
    en: { choose: 'Choose variants', add: 'Add to cart', remove: 'Remove from cart', selected: 'Selected variants', change: 'Change variants', cart: 'View cart', cartTitle: 'Your cart', empty: 'Your cart is empty', quantity: 'Quantity', back: 'Back to configurator' },
})[props.locale]);
const cartActionsCopy = computed(() => ({
    es: { download: 'Descargar', buy: 'Comprar' },
    it: { download: 'Scarica', buy: 'Acquista' },
    en: { download: 'Download', buy: 'Buy' },
})[props.locale]);
const productDetailsCopy = computed(() => ({
    es: { back: 'Volver al configurador', description: 'Descripción', features: 'Características', variants: 'Variantes', unavailable: 'No hay una descripción disponible.', error: 'No se pudieron cargar los detalles del producto.', previous: 'Imagen anterior', next: 'Imagen siguiente' },
    it: { back: 'Torna al configuratore', description: 'Descrizione', features: 'Caratteristiche', variants: 'Varianti', unavailable: 'Nessuna descrizione disponibile.', error: 'Impossibile caricare i dettagli del prodotto.', previous: 'Immagine precedente', next: 'Immagine successiva' },
    en: { back: 'Back to configurator', description: 'Description', features: 'Features', variants: 'Variants', unavailable: 'No description is available.', error: 'Product details could not be loaded.', previous: 'Previous image', next: 'Next image' },
})[props.locale]);
const selectedProductView = ref<ProductDetailsView | null>(null);
const productDetailsScroll = ref<HTMLElement | null>(null);
const productDetailsImageIndex = ref(0);
let configuratorScrollPosition = 0;

const openProductDetails = async (context: Pick<ProductDetailsView, 'productId' | 'category' | 'key'>) => {
    configuratorScrollPosition = window.scrollY;
    selectedProductView.value = { ...context, details: null, variantId: null, loading: true, error: '' };
    productDetailsImageIndex.value = 0;
    await nextTick();
    window.scrollTo({ top: 0, behavior: 'auto' });

    try {
        const response = await fetch(`/configurator/catalog/products/${context.productId}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('details');
        const payload = await response.json();
        if (!selectedProductView.value || selectedProductView.value.productId !== context.productId) return;
        const details = payload.product as ProductDetails;
        selectedProductView.value.details = details;
        selectedProductView.value.variantId = details.variants[0]?.id ?? null;
    } catch {
        if (selectedProductView.value?.productId === context.productId) {
            selectedProductView.value.error = productDetailsCopy.value.error;
        }
    } finally {
        if (selectedProductView.value?.productId === context.productId) selectedProductView.value.loading = false;
    }
};
const closeProductDetails = async () => {
    selectedProductView.value = null;
    await nextTick();
    window.requestAnimationFrame(() => window.scrollTo({ top: configuratorScrollPosition, behavior: 'auto' }));
};
const updateProductDetailsImageIndex = () => {
    const element = productDetailsScroll.value;
    if (!element || element.clientWidth === 0) return;
    productDetailsImageIndex.value = Math.round(element.scrollLeft / element.clientWidth);
};
const moveProductDetailsImage = (direction: -1 | 1) => {
    const images = selectedProductView.value?.details?.images ?? [];
    if (!images.length) return;
    const next = Math.min(images.length - 1, Math.max(0, productDetailsImageIndex.value + direction));
    productDetailsImageIndex.value = next;
    productDetailsScroll.value?.scrollTo({ left: next * (productDetailsScroll.value.clientWidth || 1), behavior: 'smooth' });
};

const singleQuantity = (key: string) => {
    if (props.locale !== 'it') return false;
    const p = rawDiscountProducts.value.find(p => p.key === key);
    return !!p && !!props.promotionProducts?.some(offer => offer.id === p.productId && offer.singleQuantity);
};
const cartQuantity = (key: string) => singleQuantity(key) ? 1 : cartQuantities.value[key] ?? 1;
const setCartQuantity = (key: string, quantity: number) => {
    cartQuantities.value = { ...cartQuantities.value, [key]: singleQuantity(key) ? 1 : Number.isFinite(quantity) ? Math.max(1, Math.trunc(quantity)) : 1 };
};
const setCartQuantityFromInput = (key: string, event: Event) => {
    const input = event.target as HTMLInputElement;
    const quantity = Number.parseInt(input.value, 10);
    setCartQuantity(key, Number.isFinite(quantity) ? quantity : 1);
    input.value = String(cartQuantity(key));
};
const openVariantPicker = (vehicle: Vehicle) => { variantPickerVehicle.value = vehicle; };
const closeVariantPicker = () => { variantPickerVehicle.value = null; };
const openCameraVariantPicker = (camera: SimpleOption) => { cameraVariantPicker.value = camera; };
const closeCameraVariantPicker = () => { cameraVariantPicker.value = null; };
const returnToConfigurator = async () => {
    variantPickerVehicle.value = null;
    showCart.value = false;
    openSteps.value = promotionRadioId.value ? ['screen'] : [];
    await nextTick();
    window.requestAnimationFrame(() => {
        if (promotionRadioId.value) {
            document.getElementById(`screen-product-${promotionRadioId.value}`)?.scrollIntoView({ behavior: 'auto', block: 'center' });
            return;
        }
        document.getElementById(isUniversalMode.value ? 'screen-step-content' : 'mobile-vehicle-marker')
            ?.scrollIntoView({ behavior: 'auto', block: 'start' });
    });
};
const openCartFromVariantPicker = () => {
    closeVariantPicker();
    closeCameraVariantPicker();
    showCart.value = true;
};
const cartVehicleTitle = (category: string) => {
    if (!isSpecificMode.value || !selectedBrand.value || !selectedModel.value || !selectedYear.value) return '';
    const word = { es: 'para', it: 'per', en: 'for' }[props.locale];
    return `${category} ${word} ${selectedBrand.value} ${displayVehicleModel(selectedModel.value)} ${selectedYear.value}`;
};
const quotePreviewHtml = ref('');
const invoicePreviewBody = ref('');
const quotePreviewFrame = ref<HTMLIFrameElement | null>(null);
const quotePrintDocument = ref<HTMLElement | null>(null);
watch(quotePreviewHtml, async (html) => {
    await nextTick();
    const host = quotePrintDocument.value;
    if (!html || !host) return;
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const root = host.shadowRoot ?? host.attachShadow({ mode: 'open' });
    root.replaceChildren();
    doc.querySelectorAll('style').forEach((style) => root.append(style.cloneNode(true)));
    const style = document.createElement('style');
    style.textContent = ':host { display: block; color: #292727; font: 11px Arial, Helvetica, sans-serif; }';
    root.append(style);
    root.append(...Array.from(doc.body.childNodes));
});
const handleCartHistoryBack = () => {
    if (quotePreviewHtml.value) {
        if (invoicePreviewBody.value && invoiceSaving.value) {
            window.history.pushState({ autoradioQuote: true }, '', window.location.href);
            return;
        }
        quotePreviewHtml.value = '';
        if (invoicePreviewBody.value) {
            invoicePreviewBody.value = '';
            quoteGenerationError.value = null;
            showQuoteModal.value = true;
        }
        return;
    }
    if (showCart.value) void returnToConfigurator();
};
const handlePrintPreviewNavigation = (event: MessageEvent) => {
    if (event.origin !== window.location.origin) return;
    if (quotePreviewHtml.value && event.source === quotePreviewFrame.value?.contentWindow) {
        if (event.data?.type === 'autoradio:print-quote') {
            window.print();
            return;
        }
        if (!['autoradio:return-to-cart', 'autoradio:return-to-configurator'].includes(event.data?.type)) return;
        window.history.back();
    }
    if (event.data?.type === 'autoradio:return-to-configurator') void returnToConfigurator();
};
watch(showCart, async (isOpen, wasOpen) => {
    showCartScrollHint.value = false;
    if (isOpen && !wasOpen) window.history.pushState({ autoradioCart: true }, '', window.location.href);
    if (isOpen) {
        await nextTick();
        const el = cartScroll.value;
        showCartScrollHint.value = !!el && el.scrollTop === 0 && el.scrollHeight > el.clientHeight;
    }
});
const isScreenChoiceSelected = (choice: VariantChoice) => selectedScreenVariantIds.value.includes(choice.id);
const toggleScreenChoiceInCart = (choice: VariantChoice) => {
    if (isScreenChoiceSelected(choice)) {
        removeSelectedScreen(choice.id);
        return;
    }

    selectedScreenVariantIds.value = [...selectedScreenVariantIds.value, choice.id];
    setCartQuantity(`screen:${choice.id}`, 1);
};
const selectedScreensForVehicle = (vehicle: Vehicle) =>
    vehicle.variants.flatMap(screenVariantChoices).filter((choice) => selectedScreenVariantIds.value.includes(choice.id));
const screenChoicesForVehicle = (vehicle: Vehicle) =>
    visibleScreenVariants(vehicle).flatMap(screenVariantChoices);
const singleScreenChoice = (vehicle: Vehicle) => {
    const choices = screenChoicesForVehicle(vehicle);
    return choices.length === 1 ? choices[0] : null;
};

const screenVariantChoices = (variant: Variant): VariantChoice[] =>
    variant.colorOptions.length > 0 ? variant.colorOptions : [variant];

const selectedScreenChoice = (variant: Variant): VariantChoice =>
    screenVariantChoices(variant).find((choice) => selectedScreenVariantIds.value.includes(choice.id))
        ?? screenVariantChoices(variant).find((choice) => !isScreenChoiceOverBudget(choice))
        ?? screenVariantChoices(variant)[0];

const normalizedBudget = computed(() => {
    const value = Number.parseFloat(customerBudget.value.replace(',', '.'));

    return Number.isFinite(value) && value > 0 ? value : null;
});

const isScreenChoiceOverBudget = (choice: VariantChoice) =>
    normalizedBudget.value !== null && choice.price > normalizedBudget.value;

const isScreenVariantOverBudget = (variant: Variant) =>
    screenVariantChoices(variant).every(isScreenChoiceOverBudget);

const touchedOverBudgetVariantId = ref<number | null>(null);
let touchedOverBudgetTimer: number | null = null;

const showOverBudgetMessageOnTouch = (variant: Variant, event: PointerEvent) => {
    if (event.pointerType !== 'touch' || !isScreenVariantOverBudget(variant)) return;

    touchedOverBudgetVariantId.value = variant.id;
    if (touchedOverBudgetTimer !== null) window.clearTimeout(touchedOverBudgetTimer);
    touchedOverBudgetTimer = window.setTimeout(() => {
        touchedOverBudgetVariantId.value = null;
        touchedOverBudgetTimer = null;
    }, 2200);
};

onBeforeUnmount(() => {
    window.removeEventListener('resize', updateVehicleViewport);
    if (touchedOverBudgetTimer !== null) window.clearTimeout(touchedOverBudgetTimer);
});

const isPreferredScreenVariant = (variant: Variant) => {
    const title = variant.title.toLocaleLowerCase();

    return /8\s*core/i.test(title)
        && /(?:^|[^0-9])4\s*g(?:[^0-9]|$)/i.test(title)
        && /(?:^|[^0-9])64\s*g(?:[^0-9]|$)/i.test(title);
};

const isRecommendedScreenVariant = (screen: Vehicle, variant: Variant) => {
    const preferredVariants = screen.variants.filter(isPreferredScreenVariant);
    if (preferredVariants.length > 0) {
        return isPreferredScreenVariant(variant);
    }

    const lowestEightCoreVariant = screen.variants
        .filter((candidate) => /8\s*core/i.test(candidate.title))
        .map((candidate) => ({
            variant: candidate,
            price: Math.min(...screenVariantChoices(candidate).map((choice) => choice.price)),
        }))
        .sort((first, second) => first.price - second.price || first.variant.id - second.variant.id)[0]?.variant;

    return lowestEightCoreVariant?.id === variant.id;
};

const screenHasAffordableVariant = (screen: Vehicle) =>
    screen.variants.some((variant) => !isScreenVariantOverBudget(variant));

const affordableSpecificScreens = computed(() =>
    compatibleVehicles.value.filter(screenHasAffordableVariant),
);

const affordableUniversalScreens = computed(() =>
    universalScreens.value.filter(screenHasAffordableVariant),
);

const hasSpecificScreenVariants = computed(() =>
    compatibleVehicles.value.some((screen) =>
        screen.variants.some((variant) => screenVariantChoices(variant).length > 0),
    ),
);

const hasNoSpecificScreenForBudget = computed(() =>
    isSpecificMode.value
    && normalizedBudget.value !== null
    && selectedModel.value !== null
    && hasSpecificScreenVariants.value
    && affordableSpecificScreens.value.length === 0,
);

const lowestSpecificVariantPrice = computed(() => {
    const prices = compatibleVehicles.value.flatMap((screen) =>
        screen.variants.flatMap((variant) =>
            screenVariantChoices(variant).map((choice) => choice.price),
        ),
    );

    return prices.length > 0 ? Math.min(...prices) : null;
});

const useLowestSpecificVariantBudget = () => {
    if (lowestSpecificVariantPrice.value === null) return;

    customerBudget.value = lowestSpecificVariantPrice.value.toFixed(2);
};

const displayedScreenVehicles = computed(() => {
    const screens = isUniversalMode.value
        ? selectedUniversalDin.value === null
            ? []
            : affordableUniversalScreens.value.filter((screen) => screen.din === selectedUniversalDin.value)
        : affordableSpecificScreens.value;
    return promotionRadioId.value !== null
        ? screens.filter((screen) => screen.id === promotionRadioId.value)
        : screens;
});

const displayedScreenOptionCount = computed(() => displayedScreenVehicles.value.length);

const allScreenVehicles = computed(() => [...specificScreens.value, ...universalScreens.value]);
const selectableScreenVehicles = computed(() =>
    isUniversalMode.value ? universalScreens.value : compatibleVehicles.value,
);

const isScreenVariantSelected = (variant: Variant) =>
    screenVariantChoices(variant).some((choice) => selectedScreenVariantIds.value.includes(choice.id));

const toggleScreenVariant = (variant: Variant) => {
    if (isScreenVariantOverBudget(variant)) return;

    const choiceIds = screenVariantChoices(variant).map((choice) => choice.id);
    const withoutGroup = selectedScreenVariantIds.value.filter((selectedId) => !choiceIds.includes(selectedId));
    selectedScreenVariantIds.value = isScreenVariantSelected(variant)
        ? withoutGroup
        : [...withoutGroup, selectedScreenChoice(variant).id];
};

const removeSelectedScreen = (variantId: number) => {
    selectedScreenVariantIds.value = selectedScreenVariantIds.value.filter(
        (selectedId) => selectedId !== variantId,
    );
};

const selectScreenColor = (variant: Variant, event: Event) => {
    const variantId = Number((event.target as HTMLSelectElement).value);
    const choice = screenVariantChoices(variant).find((candidate) => candidate.id === variantId);
    if (!choice || isScreenChoiceOverBudget(choice)) return;

    const choiceIds = screenVariantChoices(variant).map((choice) => choice.id);
    selectedScreenVariantIds.value = [
        ...selectedScreenVariantIds.value.filter((selectedId) => !choiceIds.includes(selectedId)),
        variantId,
    ];
};

const vehicleForScreenVariant = (variantId: number) =>
    selectableScreenVehicles.value.find((vehicle) =>
        vehicle.variants.some((variant) =>
            screenVariantChoices(variant).some((choice) => choice.id === variantId),
        ),
    ) ?? null;

const screenImage = (vehicle: Vehicle) =>
    vehicle.image
    ?? vehicle.variants.flatMap(screenVariantChoices).find((variant) => variant.image)?.image
    ?? null;

const selectedDashboardVariants = ref<Record<number, string>>({});

const dashboardChoices = (vehicle: Vehicle) =>
    [...new Set(vehicle.variants.flatMap((variant) => variant.dashboardVariant ? [variant.dashboardVariant] : []))]
        .sort((first, second) => first.localeCompare(second))
        .map((variant) => ({
            variant,
            image: vehicle.originalDashboardImages.find((image) => image.variant === variant),
        }));

const requiresDashboardChoice = (vehicle: Vehicle) =>
    dashboardChoices(vehicle).length >= 2;

const selectedDashboardVariant = (vehicle: Vehicle) =>
    selectedDashboardVariants.value[vehicle.id] ?? null;

const visibleScreenVariants = (vehicle: Vehicle) => {
    if (!requiresDashboardChoice(vehicle)) return vehicle.variants;

    const selected = selectedDashboardVariant(vehicle);
    return selected
        ? vehicle.variants.filter((variant) => variant.dashboardVariant === selected)
        : [];
};

const selectDashboardVariant = (vehicle: Vehicle, variant: string) => {
    const vehicleChoiceIds = vehicle.variants.flatMap((item) => screenVariantChoices(item).map((choice) => choice.id));
    selectedScreenVariantIds.value = selectedScreenVariantIds.value.filter((id) => !vehicleChoiceIds.includes(id));
    selectedDashboardVariants.value = { ...selectedDashboardVariants.value, [vehicle.id]: variant };
};

const changeDashboardVariant = (vehicle: Vehicle) => {
    const vehicleChoiceIds = vehicle.variants.flatMap((item) => screenVariantChoices(item).map((choice) => choice.id));
    selectedScreenVariantIds.value = selectedScreenVariantIds.value.filter((id) => !vehicleChoiceIds.includes(id));

    const selections = { ...selectedDashboardVariants.value };
    delete selections[vehicle.id];
    selectedDashboardVariants.value = selections;
};

const dashboardReferenceImages = (vehicle: Vehicle) => {
    if (!requiresDashboardChoice(vehicle)) return vehicle.originalDashboardImages;

    const selected = selectedDashboardVariant(vehicle);
    const selectedImage = selected
        ? vehicle.originalDashboardImages.find((image) => image.variant === selected)
        : null;

    return selectedImage ? [selectedImage] : [];
};

const dashboardReferenceLabel = (vehicle: Vehicle) =>
    t(dashboardReferenceImages(vehicle).length === 1
        ? 'screen.original_radio_compatible_one'
        : 'screen.original_radio_compatible_many');

const dashboardVariantLabel = (variant: string) => {
    const key = 'screen.original_radio_variant';
    const translated = t(key, { variant });

    if (translated !== key) return translated;

    return {
        es: `Variante ${variant}`,
        it: `Variante ${variant}`,
        en: `Variant ${variant}`,
    }[props.locale];
};

const changeDashboardVariantLabel = () => {
    const key = 'screen.change_original_radio_variant';
    const translated = t(key);

    if (translated !== key) return translated;

    return {
        es: 'Cambiar variante',
        it: 'Cambia variante',
        en: 'Change variant',
    }[props.locale];
};

const failedVehicleImage = ref<string | null>(null);
const zoomedImage = ref<{ src: string; alt: string } | null>(null);

const openImageZoom = (src: string, alt: string) => {
    zoomedImage.value = { src, alt };
};

const zoomProductDescriptionImage = (event: MouseEvent) => {
    const image = event.target;
    if (!(image instanceof HTMLImageElement)) return;
    event.preventDefault();
    openImageZoom(image.currentSrc || image.src, image.alt || selectedProductView.value?.details?.title || '');
};

const closeImageZoom = () => {
    zoomedImage.value = null;
};

const closeImageZoomOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        closeImageZoom();
    }
};

let variantScrollElement: HTMLElement | null = null;
let variantScrollVelocity = 0;
let variantScrollFrame: number | null = null;

const stopVariantAutoScroll = () => {
    variantScrollVelocity = 0;
    variantScrollElement = null;

    if (variantScrollFrame !== null) {
        window.cancelAnimationFrame(variantScrollFrame);
        variantScrollFrame = null;
    }
};

const runVariantAutoScroll = () => {
    if (!variantScrollElement || variantScrollVelocity === 0) {
        variantScrollFrame = null;
        return;
    }

    const previousScrollTop = variantScrollElement.scrollTop;
    variantScrollElement.scrollTop += variantScrollVelocity;

    if (variantScrollElement.scrollTop === previousScrollTop) {
        variantScrollVelocity = 0;
        variantScrollFrame = null;
        return;
    }

    variantScrollFrame = window.requestAnimationFrame(runVariantAutoScroll);
};

const updateVariantAutoScroll = (event: PointerEvent) => {
    if (event.pointerType !== 'mouse') {
        stopVariantAutoScroll();
        return;
    }

    const element = event.currentTarget as HTMLElement;
    const bounds = element.getBoundingClientRect();
    const edgeSize = Math.min(72, bounds.height / 3);
    const distanceFromTop = event.clientY - bounds.top;
    const distanceFromBottom = bounds.bottom - event.clientY;

    variantScrollElement = element;

    if (distanceFromBottom < edgeSize) {
        variantScrollVelocity = 1 + (1 - distanceFromBottom / edgeSize) * 7;
    } else if (distanceFromTop < edgeSize) {
        variantScrollVelocity = -(1 + (1 - distanceFromTop / edgeSize) * 7);
    } else {
        variantScrollVelocity = 0;
    }

    if (variantScrollVelocity === 0) {
        if (variantScrollFrame !== null) {
            window.cancelAnimationFrame(variantScrollFrame);
            variantScrollFrame = null;
        }
        return;
    }

    if (variantScrollFrame === null) {
        variantScrollFrame = window.requestAnimationFrame(runVariantAutoScroll);
    }
};

const CONFIGURATOR_STATE_KEY = 'autoradiocanario-configurator-state-v2';
const CONFIGURATOR_STATE_TTL = 60 * 60 * 1000;
let configuratorStateHydrated = false;

const restoreConfiguratorState = async () => {
    try {
        const rawState = window.localStorage.getItem(CONFIGURATOR_STATE_KEY);

        if (!rawState) return;

        const stored = JSON.parse(rawState);

        if (!stored?.expiresAt || stored.expiresAt <= Date.now() || !stored?.state) {
            window.localStorage.removeItem(CONFIGURATOR_STATE_KEY);
            return;
        }

        const state = stored.state;
        configuratorMode.value = state.configuratorMode === 'specific' || state.configuratorMode === 'universal'
            ? state.configuratorMode
            : null;
        selectedUniversalDin.value = state.selectedUniversalDin === '1DIN' || state.selectedUniversalDin === '2DIN'
            ? state.selectedUniversalDin
            : null;
        const brand = typeof state.selectedBrand === 'string' && brands.value.includes(state.selectedBrand)
            ? state.selectedBrand
            : null;
        const year = Number.isInteger(state.selectedYear) ? state.selectedYear : null;
        const modelIsValid = brand !== null && year !== null && typeof state.selectedModel === 'string'
            && compatibilityEntries.value.some((entry) =>
                entry.brand === brand
                && sameVehicleModel(entry.model, state.selectedModel, entry.brand)
                && entry.yearFrom !== null
                && entry.yearTo !== null
                && year >= entry.yearFrom
                && year <= entry.yearTo
            );

        selectedBrand.value = brand;
        await nextTick();
        selectedYear.value = year;
        customerBudget.value = typeof state.customerBudget === 'string' ? state.customerBudget : '';
        await nextTick();
        selectedModel.value = modelIsValid ? pickerModelName(brand, state.selectedModel) : null;
        if (selectedBrand.value && selectedModel.value && selectedYear.value !== null) {
            await loadSpecificScreens(selectedBrand.value, selectedModel.value, selectedYear.value);
        }
        if (configuratorMode.value === 'universal' && selectedUniversalDin.value !== null) {
            await loadUniversalScreens(selectedUniversalDin.value);
        }
        if (Array.isArray(state.selectedCameraKeys) && state.selectedCameraKeys.length > 0) {
            await loadCameras();
        }
        if (Array.isArray(state.selectedSpeakerKeys) && state.selectedSpeakerKeys.length > 0) {
            await loadSpeakers();
        }
        const storedCustomKeys = Array.isArray(state.selectedCustomProductKeys)
            ? state.selectedCustomProductKeys.filter((key: unknown): key is string => typeof key === 'string')
            : [];
        if (storedCustomKeys.length > 0) {
            await loadCustomProducts();
        }

        const availableVariantIds = new Set(
            allScreenVehicles.value.flatMap((vehicle) =>
                vehicle.variants.flatMap((variant) => screenVariantChoices(variant).map((choice) => choice.id)),
            ),
        );
        const availableCameraKeys = new Set(cameraOptions.value.map((option) => option.key));
        const availableSpeakerKeys = new Set(speakerOptions.value.map((option) => option.key));
        const availableInstallationKeys = new Set(props.installationOptions.map((option) => option.key));

        selectedScreenVariantIds.value = Array.isArray(state.selectedScreenVariantIds)
            ? state.selectedScreenVariantIds.filter((id: unknown) => typeof id === 'number' && availableVariantIds.has(id))
            : [];
        promotionRadioId.value = typeof state.promotionRadioId === 'number'
            && allScreenVehicles.value.some((vehicle) => vehicle.id === state.promotionRadioId
                && vehicle.variants.flatMap(screenVariantChoices).some((choice) => selectedScreenVariantIds.value.includes(choice.id)))
            ? state.promotionRadioId : null;
        if (configuratorMode.value === null) {
            const universalVariantIds = new Set(
                universalScreens.value.flatMap((vehicle) =>
                    vehicle.variants.flatMap((variant) => screenVariantChoices(variant).map((choice) => choice.id)),
                ),
            );
            configuratorMode.value = selectedScreenVariantIds.value.some((id) => universalVariantIds.has(id))
                ? 'universal'
                : brand !== null || modelIsValid ? 'specific' : null;
        }
        if (configuratorMode.value === 'universal' && selectedUniversalDin.value === null) {
            const restoredUniversalScreen = universalScreens.value.find((screen) =>
                screen.variants.some((variant) =>
                    screenVariantChoices(variant).some((choice) => selectedScreenVariantIds.value.includes(choice.id)),
                ),
            );
            selectedUniversalDin.value = restoredUniversalScreen?.din === '1DIN' || restoredUniversalScreen?.din === '2DIN'
                ? restoredUniversalScreen.din
                : null;
        }
        const storedCameraKeys: string[] = Array.isArray(state.selectedCameraKeys)
            ? state.selectedCameraKeys.filter((key: unknown): key is string => typeof key === 'string')
            : [];
        selectedCameraKeys.value = storedCameraKeys
            .map((key) => key.replace(/--variant-\d+$/, ''))
            .filter((key) => availableCameraKeys.has(key));
        selectedCameraVariantIds.value = typeof state.selectedCameraVariantIds === 'object' && state.selectedCameraVariantIds !== null
            ? Object.entries(state.selectedCameraVariantIds).reduce<Record<string, number>>((variants, [key, id]) => {
                if (
                    availableCameraKeys.has(key)
                    && typeof id === 'number'
                    && cameraOptions.value.find((option) => option.key === key)?.variants?.some((variant) => variant.id === id)
                ) {
                    variants[key] = id;
                }

                return variants;
            }, {})
            : {};
        storedCameraKeys.forEach((key) => {
            const match = key.match(/^(.*)--variant-(\d+)$/);
            if (match && availableCameraKeys.has(match[1])) {
                selectedCameraVariantIds.value[match[1]] = Number(match[2]);
            }
        });
        selectedSpeakerKeys.value = Array.isArray(state.selectedSpeakerKeys)
            ? state.selectedSpeakerKeys.filter((key: unknown) => typeof key === 'string' && availableSpeakerKeys.has(key))
            : [];
        const availableCustomKeys = new Set(customProducts.value.map((product) => product.key));
        selectedCustomProductKeys.value = storedCustomKeys.filter((key) => availableCustomKeys.has(key));
        const selectedCustomKeySet = new Set(selectedCustomProductKeys.value);
        customImportCosts.value = state.customImportCosts && typeof state.customImportCosts === 'object'
            ? Object.entries(state.customImportCosts).reduce<Record<string, number>>((costs, [key, value]) => {
                const amount = Number(value);
                if (selectedCustomKeySet.has(key) && Number.isFinite(amount) && amount >= 0) costs[key] = amount;
                return costs;
            }, {})
            : {};
        cartQuantities.value = state.cartQuantities && typeof state.cartQuantities === 'object'
            ? Object.entries(state.cartQuantities).reduce<Record<string, number>>((quantities, [key, value]) => {
                const quantity = Number(value);
                if (Number.isFinite(quantity) && quantity >= 1) quantities[key] = Math.trunc(quantity);
                return quantities;
            }, {})
            : {};
        restoreImportAmount(state.customImportAmount);
        productDiscounts.value = {};
        if (state.productDiscounts && typeof state.productDiscounts === 'object') {
            Object.entries(state.productDiscounts).forEach(([key, raw]) => {
                const d = raw as { code?: unknown; kind?: unknown; value?: unknown; percentage?: unknown };
                const value = d?.value ?? d?.percentage;
                if (typeof d?.code === 'string' && typeof value === 'string') {
                    productDiscounts.value[key] = { code: d.code, kind: d.kind === 'fixed' ? 'fixed' : 'percentage', value };
                }
            });
        }
        quoteDiscountCode.value = typeof state.quoteDiscountCode === 'string' ? state.quoteDiscountCode : '';
        quoteDiscountType.value = state.quoteDiscountType === 'fixed' ? 'fixed' : 'percentage';
        quoteDiscountValue.value = typeof state.quoteDiscountValue === 'string' ? state.quoteDiscountValue : '';
        selectedSpeakerCategory.value = typeof state.selectedSpeakerCategory === 'string'
            ? state.selectedSpeakerCategory
            : '';
        selectedSpeakerSizeByCategory.value = state.selectedSpeakerSizeByCategory
            && typeof state.selectedSpeakerSizeByCategory === 'object'
            ? state.selectedSpeakerSizeByCategory
            : {};
        selectedInstallationKey.value =
            typeof state.selectedInstallationKey === 'string'
            && availableInstallationKeys.has(state.selectedInstallationKey)
                ? state.selectedInstallationKey
                : null;
        installationRequested.value = state.installationRequested === true;
        selectedPrecheckMethod.value = ['self', 'installer'].includes(state.selectedPrecheckMethod)
            ? state.selectedPrecheckMethod
            : null;
        selectedServiceZone.value = serviceZoneKeys.includes(state.selectedServiceZone)
            ? state.selectedServiceZone as ServiceZoneKey
            : null;
        postalCode.value = typeof state.postalCode === 'string' ? state.postalCode : '';
        checkedPostalCode.value = typeof state.checkedPostalCode === 'string'
            ? state.checkedPostalCode
            : null;
        resolvedInstallationArea.value = state.resolvedInstallationArea
            && typeof state.resolvedInstallationArea.name === 'string'
            && Array.isArray(state.resolvedInstallationArea.productHandles)
                ? state.resolvedInstallationArea
                : null;
        openSteps.value = Array.isArray(state.openSteps)
            ? state.openSteps.filter((step: unknown) =>
                typeof step === 'string'
                && ['vehicle', 'screen', 'camera', 'dashcam', 'speaker', 'installation'].includes(step)
            )
            : [];

        await nextTick();
    } catch {
        window.localStorage.removeItem(CONFIGURATOR_STATE_KEY);
    }
};

const applySharedConfiguration = async (configuration: SharedConfigurationPayload) => {
    const { brand, model, year } = configuration;
    const resolvedBrand = resolveAvailableBrand(brand);
    const validVehicle = resolvedBrand
        && model
        && year !== null
        && Number.isInteger(year)
        && compatibilityEntries.value.some((entry) =>
            entry.brand === resolvedBrand
            && sameVehicleModel(entry.model, model, entry.brand)
            && entry.yearFrom !== null
            && entry.yearTo !== null
            && year >= entry.yearFrom
            && year <= entry.yearTo
        );
    const containsUniversalScreen = configuration.screens.some((screen) =>
        universalScreens.value.some((candidate) => candidate.handle === screen.product),
    );
    configuratorMode.value = configuration.mode === 'universal' || (!validVehicle && containsUniversalScreen)
        ? 'universal'
        : 'specific';
    const sharedUniversalScreen = configuration.screens
        .map((screen) => universalScreens.value.find((candidate) => candidate.handle === screen.product))
        .find((screen): screen is Vehicle => Boolean(screen));
    selectedUniversalDin.value = configuration.din === '1DIN' || configuration.din === '2DIN'
        ? configuration.din
        : sharedUniversalScreen?.din === '1DIN' || sharedUniversalScreen?.din === '2DIN'
            ? sharedUniversalScreen.din
            : null;

    selectedBrand.value = validVehicle ? resolvedBrand : null;
    await nextTick();
    selectedYear.value = validVehicle ? year : null;
    await nextTick();
    selectedModel.value = validVehicle ? pickerModelName(resolvedBrand, model) : null;
    if (selectedBrand.value && selectedModel.value && selectedYear.value !== null) {
        await loadSpecificScreens(selectedBrand.value, selectedModel.value, selectedYear.value);
    }
    if (configuratorMode.value === 'universal' && selectedUniversalDin.value !== null) {
        await loadUniversalScreens(selectedUniversalDin.value);
    }
    if (configuration.cameras.length > 0) await loadCameras();
    if (configuration.speakers.length > 0) await loadSpeakers();
    await nextTick();

    const restoredDashboardVariants: Record<number, string> = {};
    selectedScreenVariantIds.value = configuration.screens.flatMap((screen) => {
        const vehicle = allScreenVehicles.value.find((candidate) => candidate.handle === screen.product);
        const token = screen.variant;
        const variant = vehicle?.variants
            .flatMap(screenVariantChoices)
            .find((candidate) =>
                String(candidate.id) === token
                || candidate.shopifyVariantId === token
                || candidate.sku === token
            );

        if (vehicle && variant?.dashboardVariant && requiresDashboardChoice(vehicle)) {
            restoredDashboardVariants[vehicle.id] = variant.dashboardVariant;
        }

        return variant ? [variant.id] : [];
    });
    selectedDashboardVariants.value = restoredDashboardVariants;

    const visibleCameraKeys = new Set(visibleCameraOptions.value.map((camera) => camera.key));
    selectedCameraKeys.value = configuration.cameras
        .map((key) => key.replace(/--variant-\d+$/, ''))
        .filter((key) => visibleCameraKeys.has(key));
    configuration.cameras.forEach((key) => {
        const match = key.match(/^(.*)--variant-(\d+)$/);
        if (match && visibleCameraKeys.has(match[1])) {
            selectedCameraVariantIds.value[match[1]] = Number(match[2]);
        }
    });
    const speakerKeys = new Set(speakerOptions.value.map((speaker) => speaker.key));
    selectedSpeakerKeys.value = configuration.speakers.filter((key) => speakerKeys.has(key));
    for (const [key, quantity] of Object.entries(configuration.quantities ?? {})) {
        setCartQuantity(key, quantity);
    }
    customImportCosts.value = Object.fromEntries(Object.entries(configuration.importCosts ?? {}).map(([key, value]) => [key, Number(value)]));
    const customKeys = new Set(customProducts.value.map((product) => product.key));
    selectedCustomProductKeys.value = configuration.customProducts.filter((key) => customKeys.has(key));
    restoreImportAmount(configuration.importTotal);

    const sharedPostalCode = configuration.postalCode;
    if (sharedPostalCode && /^\d{5}$/.test(sharedPostalCode)) {
        postalCode.value = sharedPostalCode;
        await checkPostalCode();
    }

    const sharedServiceZone = configuration.serviceZone;
    selectedServiceZone.value = serviceZoneKeys.includes(sharedServiceZone as ServiceZoneKey)
        ? sharedServiceZone as ServiceZoneKey
        : null;
    const sharedPrecheck = configuration.precheck;
    selectedPrecheckMethod.value = ['self', 'installer'].includes(sharedPrecheck ?? '')
        ? sharedPrecheck as 'self' | 'installer'
        : null;
    installationRequested.value = Boolean(configuration.installation);
    await nextTick();

    const installationKey = configuration.installation;
    selectedInstallationKey.value = installationKey
        && visibleInstallationOptions.value.some((option) => option.key === installationKey)
        ? installationKey
        : null;
    openSteps.value = selectedScreenVariantIds.value.length > 0 ? ['screen'] : [];
    await nextTick();

};

const restoreSharedConfiguration = async () => {
    if (props.sharedConfiguration) {
        await applySharedConfiguration(props.sharedConfiguration);
        return true;
    }

    const params = new URLSearchParams(window.location.search);
    if (params.get('summary') !== '1') return false;

    const productHandles = params.getAll('product');
    const variantTokens = params.getAll('variant');
    await applySharedConfiguration({
        mode: params.get('mode') === 'universal'
            ? 'universal'
            : params.get('mode') === 'specific' ? 'specific' : null,
        din: params.get('din') === '1DIN' || params.get('din') === '2DIN'
            ? params.get('din') as UniversalDin
            : null,
        brand: params.get('marca') ?? params.get('brand'),
        model: params.get('model'),
        year: /^\d{4}$/.test(params.get('year') ?? '') ? Number(params.get('year')) : null,
        screens: productHandles.map((product, index) => ({
            product,
            variant: variantTokens[index] ?? '',
        })),
        cameras: params.getAll('camera'),
        speakers: params.getAll('speaker'),
        customProducts: params.getAll('custom'),
        installation: params.get('installation'),
        postalCode: params.get('postal_code'),
        serviceZone: params.get('service_zone'),
        precheck: params.get('precheck'),
    });

    return true;
};

const persistConfiguratorState = () => {
    if (!configuratorStateHydrated) return;

    try {
        window.localStorage.setItem(CONFIGURATOR_STATE_KEY, JSON.stringify({
            expiresAt: Date.now() + CONFIGURATOR_STATE_TTL,
            state: {
                configuratorMode: configuratorMode.value,
                selectedUniversalDin: selectedUniversalDin.value,
                selectedBrand: selectedBrand.value,
                selectedModel: selectedModel.value,
                selectedYear: selectedYear.value,
                customerBudget: customerBudget.value,
                selectedScreenVariantIds: selectedScreenVariantIds.value,
                promotionRadioId: promotionRadioId.value,
                selectedCameraKeys: selectedCameraKeys.value,
                selectedCameraVariantIds: selectedCameraVariantIds.value,
                selectedSpeakerCategory: selectedSpeakerCategory.value,
                selectedSpeakerSizeByCategory: selectedSpeakerSizeByCategory.value,
                selectedSpeakerKeys: selectedSpeakerKeys.value,
                selectedCustomProductKeys: selectedCustomProductKeys.value,
                customImportAmount: customImportAmount.value,
                cartQuantities: cartQuantities.value,
                productDiscounts: productDiscounts.value,
                quoteDiscountCode: quoteDiscountCode.value,
                quoteDiscountType: quoteDiscountType.value,
                quoteDiscountValue: quoteDiscountValue.value,
                selectedInstallationKey: selectedInstallationKey.value,
                installationRequested: installationRequested.value,
                selectedPrecheckMethod: selectedPrecheckMethod.value,
                selectedServiceZone: selectedServiceZone.value,
                postalCode: postalCode.value,
                checkedPostalCode: checkedPostalCode.value,
                resolvedInstallationArea: resolvedInstallationArea.value,
                openSteps: openSteps.value,
            },
        }));
    } catch {
        // Browsers may disable localStorage; the configurator must remain usable.
    }
};

watch(
    [
        selectedBrand,
        configuratorMode,
        selectedUniversalDin,
        selectedModel,
        selectedYear,
        customerBudget,
        selectedScreenVariantIds,
        selectedCameraKeys,
        selectedCameraVariantIds,
        selectedSpeakerCategory,
        selectedSpeakerSizeByCategory,
        selectedSpeakerKeys,
        selectedCustomProductKeys,
        customImportAmount,
        cartQuantities,
        promotionRadioId,
        productDiscounts,
        quoteDiscountCode,
        quoteDiscountType,
        quoteDiscountValue,
        selectedInstallationKey,
        installationRequested,
        selectedPrecheckMethod,
        selectedServiceZone,
        postalCode,
        checkedPostalCode,
        resolvedInstallationArea,
        openSteps,
    ],
    persistConfiguratorState,
    { deep: true },
);

watch(selectedScreenVariantIds, () => {
    if (!configuratorStateHydrated || promotionRadioId.value === null) return;
    const radio = allScreenVehicles.value.find((vehicle) => vehicle.id === promotionRadioId.value);
    if (radio?.variants.flatMap(screenVariantChoices).some((choice) => selectedScreenVariantIds.value.includes(choice.id))) return;
    promotionRadioId.value = null;
    const url = new URL(window.location.href);
    url.searchParams.delete('stock');
    window.history.replaceState(window.history.state, '', url);
    persistConfiguratorState();
});

onMounted(async () => {
    updateVehicleViewport();
    window.addEventListener('resize', updateVehicleViewport);
    window.addEventListener('popstate', handleCartHistoryBack);
    window.addEventListener('message', handlePrintPreviewNavigation);
    document.documentElement.lang = props.locale;
    void trackVisitorEntry(props.locale);
    if (props.homeBeta) return;
    const params = new URLSearchParams(window.location.search);
    const incomingBrand = resolveAvailableBrand(params.get('marca') ?? params.get('brand'));
    if (params.get('form') === 'autoradio') {
        openMissingVehicleForm();
    }
    const stock = props.stockSelection;
    if (stock) {
        await applySharedConfiguration({
            mode: stock.mode, din: stock.din === '1DIN' || stock.din === '2DIN' ? stock.din : null,
            brand: stock.brand, model: stock.model, year: stock.year,
            screens: [], cameras: [], speakers: [], customProducts: [],
            installation: null, postalCode: null, serviceZone: null, precheck: null,
        });
        await loadCameras();
        await loadSpeakers();
        if (stock.category === 'screen') {
            const screen = allScreenVehicles.value.find((vehicle) => vehicle.id === stock.id);
            const choice = screen?.variants.flatMap(screenVariantChoices).find((variant) => variant.id === stock.variantId);
            if (screen && choice) {
                if (choice.dashboardVariant && requiresDashboardChoice(screen)) selectedDashboardVariants.value[screen.id] = choice.dashboardVariant;
                toggleScreenChoiceInCart(choice);
            }
        }
        if (stock.category === 'camera') {
            const camera = cameraOptions.value.find((option) => option.productId === stock.id);
            if (camera) {
                if (stock.variantId) selectedCameraVariantIds.value[camera.key] = stock.variantId;
                selectedCameraKeys.value = [camera.key];
            }
        }
        if (stock.category === 'speaker') {
            const speaker = speakerOptions.value.find((option) => option.productId === stock.id);
            selectedSpeakerCategory.value = speaker?.categories[0] ?? '';
            if (speaker && selectedSpeakerCategory.value) selectedSpeakerSizeByCategory.value[selectedSpeakerCategory.value] = speaker.sizes[0] ?? '';
        }
        openSteps.value = ['screen'];
    }
    const sharedConfigurationRestored = !stock && await restoreSharedConfiguration();
    if (!stock && !sharedConfigurationRestored) {
        await restoreConfiguratorState();

        if (incomingBrand) {
            configuratorMode.value = 'specific';
            selectedYear.value = null;
            selectedModel.value = null;
            selectedScreenVariantIds.value = [];
            selectedCameraKeys.value = [];
            selectedSpeakerCategory.value = '';
            selectedSpeakerSizeByCategory.value = {};
            selectedSpeakerKeys.value = [];
            selectedInstallationKey.value = null;
            selectedBrand.value = incomingBrand;
            openSteps.value = ['vehicle'];
            await nextTick();
        }
    }
    if (!stock && !sharedConfigurationRestored && ['specific', 'universal'].includes(params.get('mode') ?? '')) {
        await setConfiguratorMode(params.get('mode') as 'specific' | 'universal');
    }
    configuratorStateHydrated = true;
    if (promotionRadioId.value) openSteps.value = ['screen'];
    if (stock) persistConfiguratorState();
    if (!stock && !sharedConfigurationRestored && params.get('pick') === 'brand') {
        await setConfiguratorMode('specific');
        await nextTick();
        mobileVehiclePicker.value?.open(true);
    }
    if (params.get('cart') === '1') showCart.value = true;
    window.addEventListener('keydown', closeImageZoomOnEscape);
    window.addEventListener('scroll', updateMobileQuoteTotals, { passive: true });
    window.addEventListener('resize', updateMobileQuoteTotals);
    window.visualViewport?.addEventListener('resize', updateMobileQuoteTotals);
    requestAnimationFrame(async () => {
        await observeQuoteTotals();
        updateMobileQuoteTotals();

        if (stock || promotionRadioId.value) {
            await nextTick();
            const card = document.getElementById(stockNeedsChoices.value ? 'stock-product-choice' : `screen-product-${promotionRadioId.value ?? stock?.id}`);
            card?.scrollIntoView({ block: 'center', behavior: 'auto' });
        }

        if (sharedConfigurationRestored) {
            await nextTick();
            await new Promise<void>((resolve) => window.requestAnimationFrame(() => resolve()));
            if (window.innerWidth >= 1024 && quoteSummaryScroll.value) {
                quoteSummaryScroll.value.scrollTop = quoteSummaryScroll.value.scrollHeight;
            }
            const selectedScreenCard = selectedVehicle.value
                ? document.getElementById(`screen-product-${selectedVehicle.value.id}`)
                : null;
            (selectedScreenCard ?? quotePanel.value)?.scrollIntoView({
                behavior: window.innerWidth < 1024 ? 'auto' : 'smooth',
                block: 'start',
            });
        }
    });
});
onBeforeUnmount(() => {
    window.removeEventListener('popstate', handleCartHistoryBack);
    window.removeEventListener('message', handlePrintPreviewNavigation);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', closeImageZoomOnEscape);
    window.removeEventListener('scroll', updateMobileQuoteTotals);
    window.removeEventListener('resize', updateMobileQuoteTotals);
    window.visualViewport?.removeEventListener('resize', updateMobileQuoteTotals);
    quoteTotalsObserver?.disconnect();
    stopVariantAutoScroll();
});
const failedBrandImage = ref<string | null>(null);

const slugifyVehiclePart = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

const selectedVehicleImageUrl = computed(() => {
    if (
        selectedBrand.value === null ||
        selectedModel.value === null ||
        selectedYear.value === null
    ) {
        return null;
    }

    const brandSlug = slugifyVehiclePart(selectedBrand.value);
    const model = selectedModel.value;
    const filename = props.vehicleImageMappings
        .filter((mapping) =>
            slugifyVehiclePart(mapping.brand) === brandSlug &&
            (sameVehicleModel(mapping.model, model, mapping.brand) || slugifyVehiclePart(mapping.model) === slugifyVehiclePart(model)) &&
            selectedYear.value! >= mapping.yearFrom &&
            selectedYear.value! <= mapping.yearTo,
        )
        .sort((first, second) =>
            (first.yearTo - first.yearFrom) - (second.yearTo - second.yearFrom),
        )[0]?.image;

    return filename ? `/images/vehicles-dark/${encodeURIComponent(filename)}` : null;
});

const brandImageUrl = (brand: string | null) => {
    if (brand === null) {
        return null;
    }

    const brandSlug = slugifyVehiclePart(brand);
    const filename = props.brandImages.find(
        (image) => slugifyVehiclePart(image.replace(/\.[^.]+$/, '')) === brandSlug,
    );

    return filename ? `/images/brands/${encodeURIComponent(filename)}` : null;
};
const selectedBrandImageUrl = computed(() => brandImageUrl(selectedBrand.value));

watch(selectedVehicleImageUrl, () => {
    failedVehicleImage.value = null;
});

watch(selectedBrandImageUrl, () => {
    failedBrandImage.value = null;
});

const cameraOptionsWithSelectedVariants = computed(() => cameraOptions.value.map((option) => {
    const variants = option.variants ?? [];
    const selectedVariant = variants.find((variant) => variant.id === selectedCameraVariantIds.value[option.key])
        ?? variants[0];

    return selectedVariant ? {
        ...option,
        variantId: selectedVariant.id,
        variantTitle: displayVariantTitle(selectedVariant.title),
        price: selectedVariant.price,
        image: option.image,
        shopifyVariantId: selectedVariant.shopifyVariantId,
        sku: selectedVariant.sku,
    } : option;
}));

const visibleCameraOptions = computed(() => {
    return cameraOptionsWithSelectedVariants.value.filter((option) => {
        if (option.isStandard || option.isDashcam) {
            return true;
        }

        if (!isSpecificMode.value) {
            return false;
        }

        if (
            selectedBrand.value === null ||
            selectedModel.value === null ||
            selectedYear.value === null
        ) {
            return false;
        }

        if (
            !option.brand ||
            !option.model ||
            option.yearFrom === null ||
            option.yearFrom === undefined ||
            option.yearTo === null ||
            option.yearTo === undefined
        ) {
            return false;
        }

        return (
            supportsVehicleCombination(
                option.brand,
                option.model,
                selectedBrand.value,
                selectedModel.value,
            ) &&
            selectedYear.value >= option.yearFrom &&
            selectedYear.value <= option.yearTo
        );
    }).toSorted((first, second) => Number(first.isStandard) - Number(second.isStandard));
});

const isCameraVariantSelected = (camera: SimpleOption, variant: VariantChoice) =>
    selectedCameraKeys.value.includes(camera.key)
    && (selectedCameraVariantIds.value[camera.key] ?? camera.variants?.[0]?.id) === variant.id;

const toggleCameraVariantInCart = (camera: SimpleOption, variant: VariantChoice) => {
    if (isCameraVariantSelected(camera, variant)) {
        toggleCamera(camera.key);
        return;
    }

    const nextVariantIds = {
        ...selectedCameraVariantIds.value,
        [camera.key]: variant.id,
    };
    const nextKeys = selectedCameraKeys.value.includes(camera.key)
        ? [...selectedCameraKeys.value]
        : cameraKeysAfterToggle(camera.key);
    const currentCameraTotal = selectedCameras.value.reduce((sum, option) => sum + option.price, 0);
    const nextCameraTotal = visibleCameraOptions.value
        .filter((option) => nextKeys.includes(option.key))
        .reduce((sum, option) => sum + (option.key === camera.key ? variant.price : option.price), 0);
    const projectedTotal = estimatedTotal.value - currentCameraTotal + nextCameraTotal;

    if (normalizedBudget.value !== null && projectedTotal > normalizedBudget.value) {
        pendingCameraSelection.value = {
            keys: nextKeys,
            overage: projectedTotal - normalizedBudget.value,
            variantIds: nextVariantIds,
        };
        return;
    }

    selectedCameraVariantIds.value = nextVariantIds;
    selectedCameraKeys.value = nextKeys;
    setCartQuantity(`camera:${camera.key}`, 1);
};

const hasSpecificCameraOption = computed(() =>
    visibleCameraOptions.value.some((camera) => !camera.isStandard && !camera.isDashcam),
);

const selectedCameras = computed(() =>
    visibleCameraOptions.value.filter((option) =>
        selectedCameraKeys.value.includes(option.key),
    ),
);
const cameraStepTitles = computed(() =>
    [
        ...selectedCameras.value.filter((camera) => !camera.isDashcam).map((camera) => truncateStepTitle(camera.title)),
        ...customCameraProducts.value.map((product) => truncateStepTitle(product.title)),
    ],
);

const pendingCameraSelection = ref<{
    keys: string[];
    overage: number;
    variantIds?: Record<string, number>;
} | null>(null);

const cameraKeysAfterToggle = (key: string) => {
    const camera = visibleCameraOptions.value.find((option) => option.key === key);
    if (camera?.isDashcam) return selectedCameraKeys.value.includes(key)
        ? selectedCameraKeys.value.filter((selectedKey) => selectedKey !== key)
        : [...selectedCameraKeys.value, key];
    const is360 = camera?.productHandle === 'camara-360-para-radios-de-coche-android-con-vista-de-ave';
    const has360 = selectedCameras.value.some(
        (option) => option.productHandle === 'camara-360-para-radios-de-coche-android-con-vista-de-ave',
    );

    if (is360) {
        const dashcams = selectedCameras.value.filter((option) => option.isDashcam).map((option) => option.key);
        return has360 ? dashcams : [...dashcams, key];
    }

    const without360 = selectedCameraKeys.value.filter(
        (selectedKey) => cameraOptions.value.find((option) => option.key === selectedKey)?.productHandle
            !== 'camara-360-para-radios-de-coche-android-con-vista-de-ave',
    );
    return without360.includes(key)
        ? without360.filter((selectedKey) => selectedKey !== key)
        : [
            ...without360.filter(
                (selectedKey) => cameraOptions.value.find((option) => option.key === selectedKey)?.productHandle
                    !== camera?.productHandle,
            ),
            key,
        ];
};

const toggleCamera = (key: string) => {
    const nextKeys = cameraKeysAfterToggle(key);
    const isAdding = !selectedCameraKeys.value.includes(key) && nextKeys.includes(key);
    const currentCameraTotal = selectedCameras.value.reduce((sum, camera) => sum + camera.price, 0);
    const nextCameraTotal = visibleCameraOptions.value
        .filter((camera) => nextKeys.includes(camera.key))
        .reduce((sum, camera) => sum + camera.price, 0);
    const projectedTotal = estimatedTotal.value - currentCameraTotal + nextCameraTotal;

    if (isAdding && normalizedBudget.value !== null && projectedTotal > normalizedBudget.value) {
        pendingCameraSelection.value = {
            keys: nextKeys,
            overage: projectedTotal - normalizedBudget.value,
        };
        return;
    }

    selectedCameraKeys.value = nextKeys;
};

const confirmCameraOverBudget = () => {
    if (!pendingCameraSelection.value) return;
    if (pendingCameraSelection.value.variantIds) {
        selectedCameraVariantIds.value = pendingCameraSelection.value.variantIds;
    }
    selectedCameraKeys.value = pendingCameraSelection.value.keys;
    pendingCameraSelection.value = null;
};

watch(normalizedBudget, () => {
    if (normalizedBudget.value === null) return;

    selectedScreenVariantIds.value = selectedScreenVariantIds.value.filter((variantId) =>
        [...specificScreens.value, ...universalScreens.value]
            .flatMap((vehicle) => vehicle.variants)
            .flatMap(screenVariantChoices)
            .some((choice) => choice.id === variantId && !isScreenChoiceOverBudget(choice)),
    );
});

const speakerCategories = computed(() =>
    [
        ...new Set(
            speakerOptions.value
                .flatMap((speaker) => speaker.categories)
                .filter((category) => category.toLocaleLowerCase() !== 'motocicleta'),
        ),
    ]
        .sort((a, b) => a.localeCompare(b)),
);

const speakerSizes = computed(() =>
    [...new Set(speakerOptions.value
        .filter((speaker) => speaker.categories.some((category) =>
            category === selectedSpeakerCategory.value,
        ))
        .flatMap((speaker) => speaker.sizes))]
        .sort((a, b) => a.localeCompare(b, undefined, { numeric: true })),
);

const selectedSpeakerSizes = computed(() =>
    selectedSpeakerSizeByCategory.value[selectedSpeakerCategory.value] ?? '',
);

const toggleSpeakerCategory = async (category: string) => {
    const isSelecting = selectedSpeakerCategory.value !== category;
    selectedSpeakerCategory.value = isSelecting ? category : '';

    if (isSelecting) await centerConfiguratorTarget('speaker-size-step');
};

const toggleSpeakerSize = async (size: string) => {
    const isSelecting = selectedSpeakerSizes.value !== size;
    selectedSpeakerSizeByCategory.value = {
        ...selectedSpeakerSizeByCategory.value,
        [selectedSpeakerCategory.value]: isSelecting ? size : '',
    };

    if (isSelecting) await centerConfiguratorTarget('speaker-options-step');
};

const formatSpeakerSize = (value: string) => {
    const slug = value
        .replace(/^.*speaker-nominal-size\./i, '')
        .replace(/-(?:pollici|pollice|pulgadas?|inches?)$/i, '');

    const size = /^\d+-\d+$/.test(slug)
        ? slug.replace('-', ',')
        : slug.replace(/-x-/gi, ' × ').replace(/-/g, ' ');

    return `${size}\u2033`;
};

const formatSpeakerCategory = (category: string) => {
    const normalized = category
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim()
        .toLocaleLowerCase();

    const translationKeys: Record<string, string> = {
        'altavoces completos': 'speaker.categories.complete_speakers',
        'kit de altavoces': 'speaker.categories.speaker_kit',
        'rango completo': 'speaker.categories.full_range',
        'full range': 'speaker.categories.full_range',
        'gamma completa': 'speaker.categories.full_range',
        'rango medio': 'speaker.categories.midrange',
        midrange: 'speaker.categories.midrange',
        'gamma media': 'speaker.categories.midrange',
        subwoofer: 'speaker.categories.subwoofer',
        tweeter: 'speaker.categories.tweeter',
        woofer: 'speaker.categories.woofer',
    };

    return translationKeys[normalized] ? t(translationKeys[normalized]) : category;
};

const visibleSpeakerOptions = computed(() =>
    selectedSpeakerCategory.value === '' || selectedSpeakerSizes.value === ''
        ? []
        : speakerOptions.value.filter((speaker) =>
            speaker.categories.includes(selectedSpeakerCategory.value) &&
            speaker.sizes.includes(selectedSpeakerSizes.value),
        ),
);

const selectedSpeakers = computed(() =>
    speakerOptions.value.filter((speaker) =>
        selectedSpeakerKeys.value.includes(speaker.key),
    ),
);
const speakerStepTitles = computed(() =>
    [
        ...selectedSpeakers.value.map((speaker) => truncateStepTitle(speaker.productTitle)),
        ...customSpeakerProducts.value.map((product) => truncateStepTitle(product.title)),
    ],
);

const toggleSpeaker = (key: string) => {
    selectedSpeakerKeys.value = selectedSpeakerKeys.value.includes(key)
        ? selectedSpeakerKeys.value.filter((selectedKey) => selectedKey !== key)
        : [...selectedSpeakerKeys.value, key];
};

const matchedInstallationZone = computed(() => {
    if (resolvedInstallationArea.value) {
        return {
            id: 0,
            name: resolvedInstallationArea.value.name,
            installerAddress: resolvedInstallationArea.value.installerAddress ?? null,
            installerPhone: resolvedInstallationArea.value.installerPhone ?? null,
            postalRanges: [],
            productHandles: resolvedInstallationArea.value.productHandles,
            productPrices: resolvedInstallationArea.value.productPrices ?? {},
            productTitles: resolvedInstallationArea.value.productTitles ?? {},
        };
    }

    if (checkedPostalCode.value === null) {
        return null;
    }

    return props.installationZones.find((zone) =>
        zone.postalRanges.some(
            (range) =>
                checkedPostalCode.value! >= range.from &&
                checkedPostalCode.value! <= range.to,
        ),
    ) ?? null;
});

const isGranCanaria = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('gran canaria') ?? false,
);

const isTenerife = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('tenerife') ?? false,
);

const isFuerteventura = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('fuerteventura') ?? false,
);

const isLanzarote = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('lanzarote') ?? false,
);

const isMadrid = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('madrid') ?? false,
);

const isBarcelona = computed(() =>
    matchedInstallationZone.value?.name
        .toLocaleLowerCase()
        .includes('barcelona') ?? false,
);

const isMalaga = computed(() =>
    normalizeInstallationValue(matchedInstallationZone.value?.name ?? '').includes('malaga'),
);

const isMurcia = computed(() =>
    normalizeInstallationValue(matchedInstallationZone.value?.name ?? '').includes('murcia'),
);

const hasThreeStepInstallationFlow = computed(() => matchedInstallationZone.value !== null);

const precheckProduct = computed(() =>
    props.installationOptions.find((option) =>
        option.subtype === 'precheck' ||
        option.title.toLocaleLowerCase().includes('precheck'),
    ) ?? null,
);

const precheckPrice = computed(() =>
    selectedPrecheckMethod.value === 'installer'
        ? (precheckProduct.value?.price ?? 25)
        : 0,
);

const serviceZones = computed(() => [
    { key: 'north' as const, label: t('installation.zone_north') },
    { key: 'capital' as const, label: t('installation.zone_capital') },
    { key: 'south' as const, label: t('installation.zone_south') },
]);

const toggleServiceZone = async (zone: ServiceZoneKey) => {
    const isSelecting = selectedServiceZone.value !== zone;
    selectedServiceZone.value = isSelecting ? zone : null;
    selectedPrecheckMethod.value = null;
    selectedInstallationKey.value = null;

    if (isSelecting) {
        await centerConfiguratorTarget(
            requiresPrecheck.value ? 'installation-precheck-step' : 'installation-final-step',
        );
    }
};

const togglePrecheckMethod = async (method: 'self' | 'installer') => {
    const isSelecting = selectedPrecheckMethod.value !== method;
    selectedPrecheckMethod.value = isSelecting ? method : null;
    selectedInstallationKey.value = null;

    if (isSelecting) await centerConfiguratorTarget('installation-final-step');
};

const removePrecheck = () => {
    selectedPrecheckMethod.value = null;
    selectedInstallationKey.value = null;
};

const hasSelectedProducts = computed(
    () => Boolean(
        selectedScreens.value.length ||
        selectedCameras.value.length ||
        selectedSpeakers.value.length ||
        selectedCustomProducts.value.length
    ),
);
watch(hasSelectedProducts, async () => {
    await nextTick();
    updateMobileQuoteTotals();
});
const requiresPrecheck = computed(
    () => selectedScreens.value.length > 0,
);
const showsInstallationZoneStep = computed(
    () => Boolean(checkedPostalCode.value && hasThreeStepInstallationFlow.value && hasSelectedProducts.value),
);
const precheckStepNumber = computed(
    () => showsInstallationZoneStep.value ? 2 : 1,
);
const finalInstallationStepNumber = computed(
    () => 1 +
        (showsInstallationZoneStep.value ? 1 : 0) +
        (requiresPrecheck.value ? 1 : 0),
);

const normalizeInstallationValue = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase()
        .replace(/\s*\+\s*/g, '+')
        .replace(/\s+/g, ' ')
        .trim();

const installationCameras = computed(() => selectedCameras.value.filter((camera) => !camera.isDashcam));
const installationCameraCount = computed(() =>
    installationCameras.value.reduce((total, camera) => total + cartQuantity(`camera:${camera.key}`), 0),
);
const requiredInstallationCombination = computed(() => {
    if (selectedCameras.value.some((camera) => camera.isDashcam)) return null;
    const hasScreen = selectedScreens.value.length > 0;
    const hasCamera = installationCameras.value.length > 0;
    const hasSpeaker = selectedSpeakers.value.length > 0;
    const hasCamera360 = installationCameras.value.some(
        (camera) => camera.productHandle === 'camara-360-para-radios-de-coche-android-con-vista-de-ave',
    );

    if (hasCamera && hasSpeaker) return null;
    if (hasSpeaker && !hasScreen) return null;

    if (hasScreen && hasSpeaker) {
        if (selectedSpeakers.value.length === 1) return '2 altavoces+pantalla';
        if (selectedSpeakers.value.length === 2) return '4 altavoces+pantalla';
        return null;
    }

    if (hasScreen && hasCamera360) return 'pantalla+camara 360';
    if (hasScreen && installationCameraCount.value >= 2) return 'pantalla+2 camara';
    if (hasScreen && hasCamera) return 'pantalla+camara';
    if (hasScreen) return 'pantalla';
    if (hasCamera360) return 'camara 360';
    if (installationCameraCount.value >= 2) return '2 camara';
    if (hasCamera) return 'camara';

    return null;
});

const optionInstallationCombination = (option: SimpleOption) => {
    const raw = option.installationRaw ?? '';
    const commaPosition = raw.indexOf(',');

    if (commaPosition >= 0) {
        return normalizeInstallationValue(raw.slice(commaPosition + 1));
    }

    return normalizeInstallationValue(option.subtype ?? '');
};

const zoneServiceMatchesSelection = (option: SimpleOption) => {
    if (selectedCameras.value.some((camera) => camera.isDashcam)) return false;
    const title = normalizeInstallationValue(option.sourceTitle ?? option.title);
    const hasScreen = selectedScreens.value.length > 0;
    const hasCamera = installationCameraCount.value > 0;
    const hasSpeaker = selectedSpeakers.value.length > 0;
    const mentionsScreen = title.includes('pantalla');
    const mentionsCamera = title.includes('camara');
    const mentionsSpeaker = title.includes('altavoc');

    if (hasScreen !== mentionsScreen || hasCamera !== mentionsCamera || hasSpeaker !== mentionsSpeaker) {
        return false;
    }

    if (hasCamera) {
        const hasCamera360 = selectedCameras.value.some(
            (camera) => camera.productHandle === 'camara-360-para-radios-de-coche-android-con-vista-de-ave',
        );
        if (hasCamera360 !== title.includes('360')) return false;
        if (installationCameraCount.value >= 2 && !/2\s*camara|trasera\s+y\s+delantera/.test(title)) return false;
        if (installationCameraCount.value === 1 && /2\s*camara|trasera\s+y\s+delantera/.test(title)) return false;
    }

    if (hasSpeaker) {
        const expectedSpeakers = selectedSpeakers.value.length === 1 ? 2 : 4;
        if (!title.includes(`${expectedSpeakers} altavoc`)) return false;
    }

    return true;
};

const installationIcons = (option: SimpleOption) => {
    const title = normalizeInstallationValue(option.sourceTitle ?? option.title);

    return {
        speaker: title.includes('altavoc'),
        camera: title.includes('camara'),
        screen: title.includes('pantalla'),
    };
};

const visibleInstallationOptions = computed(() => {
    const hasZoneManagedServices = matchedInstallationZone.value?.productHandles.some(
        (handle) => handle.startsWith('zone-service-'),
    ) ?? false;

    if (
        !matchedInstallationZone.value ||
        (hasSelectedProducts.value && !requiredInstallationCombination.value && !hasZoneManagedServices) ||
        (hasSelectedProducts.value && hasThreeStepInstallationFlow.value && !selectedServiceZone.value) ||
        (requiresPrecheck.value && !selectedPrecheckMethod.value)
    ) {
        return [];
    }

    const zoneName = normalizeInstallationValue(matchedInstallationZone.value.name);
    const matchingOptions = props.installationOptions.filter((option) => {
        const belongsToZone =
            normalizeInstallationValue(option.location ?? '') === zoneName ||
            matchedInstallationZone.value!.productHandles.includes(option.key);

        return belongsToZone &&
            option !== precheckProduct.value &&
            (option.key.startsWith('zone-service-')
                ? zoneServiceMatchesSelection(option)
                : !hasSelectedProducts.value ||
                optionInstallationCombination(option) === requiredInstallationCombination.value);
    });

    const uniqueOptions = new Map<string, SimpleOption>();
    matchingOptions.forEach((option) => {
        const key = option.key.startsWith('zone-service-')
            ? option.key
            : `${normalizeInstallationValue(option.location ?? '')}|${optionInstallationCombination(option)}`;
        if (!uniqueOptions.has(key)) uniqueOptions.set(key, option);
    });

    return [...uniqueOptions.values()].map((option) => ({
        ...option,
        title: matchedInstallationZone.value!.productTitles[option.key] ?? option.title,
        price: matchedInstallationZone.value!.productPrices[option.key] ?? option.price,
    }));
});

const handlePostalCodeInput = async () => {
    postalCode.value = postalCode.value.replace(/\D/g, '').slice(0, 5);

    if (postalCode.value.length === 5) {
        await centerConfiguratorTarget('postal-code-check', true);
    }
};

const centerInstallationResult = async () => {
    if (matchedInstallationZone.value && hasThreeStepInstallationFlow.value && hasSelectedProducts.value) {
        await centerConfiguratorTarget('installation-zone-step');
        return;
    }

    if (matchedInstallationZone.value && requiresPrecheck.value) {
        await centerConfiguratorTarget('installation-precheck-step');
        return;
    }

    if (matchedInstallationZone.value) {
        await centerConfiguratorTarget('installation-final-step');
        return;
    }

    await centerConfiguratorTarget('installation-availability-message');
};

const checkPostalCode = async () => {
    const normalized = postalCode.value.trim();

    if (!/^\d{5}$/.test(normalized)) {
        checkedPostalCode.value = null;
        resolvedInstallationArea.value = null;
        postalCodeError.value = t('errors.postal_invalid');
        await centerConfiguratorTarget('installation-availability-message');
        return;
    }

    const matchesConfiguredZone = props.installationZones.some((zone) =>
        zone.postalRanges.some(
            (range) => normalized >= range.from && normalized <= range.to,
        ),
    );

    if (matchesConfiguredZone) {
        postalCode.value = normalized;
        checkedPostalCode.value = normalized;
        resolvedInstallationArea.value = null;
        postalCodeError.value = null;
        await centerInstallationResult();
        return;
    }

    try {
        const response = await fetch(`/configurator/postal-code/${normalized}`);

        if (!response.ok) {
            throw new Error('Postal code lookup failed.');
        }

        const result = await response.json();

        postalCode.value = normalized;
        checkedPostalCode.value = normalized;
        resolvedInstallationArea.value = result.installationArea?.productHandles?.length
            ? result.installationArea
            : null;
        postalCodeError.value = null;
        await centerInstallationResult();
    } catch {
        checkedPostalCode.value = null;
        resolvedInstallationArea.value = null;
        postalCodeError.value = t('errors.postal_lookup');
        await centerConfiguratorTarget('installation-availability-message');
    }
};

const selectedInstallation = computed(
    () =>
        visibleInstallationOptions.value.find(
            (option) => option.key === selectedInstallationKey.value,
        ) ?? null,
);
const installationStepTitle = computed(() => selectedInstallation.value === null
    ? t('steps.installation')
    : truncateStepTitle(selectedInstallation.value.title));

const goToSelectedProduct = async (
    type: 'screen' | 'camera' | 'speaker' | 'installation',
    key: string | number,
) => {
    if (type === 'camera' && cameraOptions.value.find((option) => option.key === key)?.isDashcam) {
        if (!openSteps.value.includes('dashcam')) openSteps.value.push('dashcam');
        await centerConfiguratorTarget('dashcam-step-content');
        return;
    }
    if (!openSteps.value.includes(type)) {
        openSteps.value = [...openSteps.value, type];
    }

    if (type === 'speaker') {
        const speaker = speakerOptions.value.find((option) => option.key === key);

        if (speaker) {
            const categoryWithRememberedSize = speaker.categories.find((candidate) => {
                const rememberedSize = selectedSpeakerSizeByCategory.value[candidate];

                return rememberedSize && speaker.sizes.includes(rememberedSize);
            });
            const category = categoryWithRememberedSize
                ?? (speaker.categories.includes(selectedSpeakerCategory.value)
                    ? selectedSpeakerCategory.value
                    : speaker.categories[0] ?? '');
            const currentSize = selectedSpeakerSizeByCategory.value[category];
            const size = currentSize && speaker.sizes.includes(currentSize)
                ? currentSize
                : speaker.sizes[0] ?? '';

            selectedSpeakerCategory.value = category;
            selectedSpeakerSizeByCategory.value = {
                ...selectedSpeakerSizeByCategory.value,
                [category]: size,
            };
        }
    }

    if (type === 'installation') {
        installationRequested.value = true;
    }

    const scrollKey = type === 'screen'
        ? selectableScreenVehicles.value
            .flatMap((vehicle) => vehicle.variants)
            .find((variant) => screenVariantChoices(variant).some((choice) => choice.id === Number(key)))?.id ?? key
        : key;

    await nextTick();
    window.requestAnimationFrame(() => {
        document
            .getElementById(`product-${type}-${scrollKey}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
};

const productsSubtotal = computed(
    () =>
        selectedScreens.value.reduce((sum, screen) => sum + screen.price * cartQuantity(`screen:${screen.id}`), 0) +
        selectedCameras.value.reduce((sum, camera) => sum + camera.price * cartQuantity(`camera:${camera.key}`), 0) +
        selectedSpeakers.value.reduce((sum, speaker) => sum + speaker.price * cartQuantity(`speaker:${speaker.key}`), 0) +
        selectedCustomProducts.value
            .filter((product) => product.category !== 'installation')
            .reduce((sum, product) => sum + product.price * cartQuantity(`custom:${product.key}`), 0),
);

const cartItemCount = computed(() =>
    selectedScreens.value.reduce((total, screen) => total + cartQuantity(`screen:${screen.id}`), 0)
    + selectedCameras.value.reduce((total, camera) => total + cartQuantity(`camera:${camera.key}`), 0)
    + selectedSpeakers.value.reduce((total, speaker) => total + cartQuantity(`speaker:${speaker.key}`), 0)
    + selectedCustomProducts.value.reduce((total, product) => total + cartQuantity(`custom:${product.key}`), 0)
    + (selectedInstallation.value ? cartQuantity(`installation:${selectedInstallation.value.key}`) : 0)
    + (selectedPrecheckMethod.value === 'installer' ? cartQuantity('precheck:installer') : 0),
);
const cartItemCountLabel = computed(() => cartItemCount.value > 99 ? '99+' : String(cartItemCount.value));

const installationCost = computed(
    () =>
        precheckPrice.value * (selectedPrecheckMethod.value === 'installer' ? cartQuantity('precheck:installer') : 1) +
        (selectedInstallation.value?.price ?? 0) * (selectedInstallation.value ? cartQuantity(`installation:${selectedInstallation.value.key}`) : 1) +
        selectedCustomProducts.value
            .filter((product) => product.category === 'installation')
            .reduce((sum, product) => sum + product.price * cartQuantity(`custom:${product.key}`), 0),
);

type DiscountTier = {
    code: string;
    threshold: number;
    percentage?: number;
    fixedAmount?: number;
};

const discountTiers: DiscountTier[] = [
    { code: 'Vip', threshold: 900, fixedAmount: 50 },
    { code: 'Pro', threshold: 500, percentage: 3 },
    { code: 'Base', threshold: 300, percentage: 2 },
];
const rawDiscountProducts = computed(() => [
    ...selectedScreens.value.map((p) => ({ key: `screen:${p.id}`, productId: vehicleForScreenVariant(p.id)?.id, type: 'variant' as const, id: p.id, title: `${vehicleForScreenVariant(p.id)?.title ?? t('screen.label')} — ${displayVariantTitle(p.title)}`, price: p.price })),
    ...selectedCameras.value.map((p) => ({ key: `camera:${p.key}`, productId: p.productId, type: p.variantId ? 'variant' as const : 'product' as const, id: p.variantId ?? p.productId ?? 0, title: p.productTitle ?? p.title, price: p.price })),
    ...selectedSpeakers.value.map((p) => ({ key: `speaker:${p.key}`, productId: p.productId, type: p.variantId ? 'variant' as const : 'product' as const, id: p.variantId ?? p.productId ?? 0, title: p.productTitle, price: p.price })),
    ...selectedCustomProducts.value.filter((p) => p.category !== 'installation').map((p) => ({ key: `custom:${p.key}`, productId: p.productId, type: p.variantId ? 'variant' as const : 'product' as const, id: p.variantId ?? p.productId, title: [p.title, p.variantTitle].filter(Boolean).join(' — '), price: p.price })),
]);
const discountProducts = computed(() => {
    const grouped = new Map<string, (typeof rawDiscountProducts.value)[number] & { quantity: number }>();
    rawDiscountProducts.value.forEach((p) => {
        const key = `${p.type}:${p.id}`;
        const quantity = cartQuantity(p.key) + (grouped.get(key)?.quantity ?? 0);
        grouped.set(key, { ...p, key, quantity });
    });
    return [...grouped.values()];
});
const promotionForProduct = (id: number | null | undefined, variantId?: number | null) => props.promotionProducts?.find((p) => p.id === id && (p.discountVariantId == null || p.discountVariantId === variantId));
const hasPromotions = computed(() => discountProducts.value.some((p) => promotionForProduct(p.productId, p.type === 'variant' ? p.id : null)));
const setProductDiscount = (key: string, field: 'code' | 'kind' | 'value', value: string) => {
    const current = productDiscounts.value[key] ?? { code: '', kind: 'percentage' as const, value: '' };
    productDiscounts.value[key] = field === 'kind'
        ? { ...current, kind: value === 'fixed' ? 'fixed' : 'percentage', value: '' }
        : { ...current, [field]: value };
    quoteDiscountCode.value = '';
    quoteDiscountValue.value = '';
};
const selectedProductDiscounts = computed(() => discountProducts.value.flatMap((p) => {
    const promotion = promotionForProduct(p.productId, p.type === 'variant' ? p.id : null);
    const cents = Math.round(p.price * 100) * p.quantity;
    const gift = promotion ? christmasGiftCents(p.price, promotion.discountPercent, promotion.christmasDiscountCents ?? 0) : 0;
    if (promotion && gift > 0) {
        const value = Math.floor((cents * promotion.discountPercent + 50) / 100) + gift * p.quantity;
        const label = `${promotion.discountPercent}% + ${euroFormatter.value.format(gift * p.quantity / 100)}`;
        return [{ ...p, code: props.locale === 'es' ? 'Oferta y regalo de Navidad' : 'Offerta e Regalo di Natale', kind: 'fixed' as const, label, value, amount: value / 100 }];
    }
    const d = hasPromotions.value
        ? (promotion && promotion.discountPercent > 0 ? { code: props.locale === 'es' ? 'Oferta' : 'Offerta', kind: 'percentage' as const, value: String(promotion.discountPercent) } : null)
        : productDiscounts.value[p.key];
    if (!d?.code.trim()) return [];
    const value = Math.round(Number(d.value.replace(',', '.')) * 100);
    if (!Number.isFinite(value) || value < 1 || value > (d.kind === 'fixed' ? 99999999 : 10000)) return [];
    const amount = d.kind === 'fixed' ? Math.min(cents, value) : Math.floor((cents * value + 5000) / 10000);
    if (amount <= 0) return [];
    const label = d.kind === 'fixed' ? euroFormatter.value.format(amount / 100) : `${value / 100}%`;
    return [{ ...p, code: d.code.trim(), kind: d.kind, label, value, amount: amount / 100 }];
}));
const hasProductDiscounts = computed(() => selectedProductDiscounts.value.length > 0);
const productDiscountAmount = computed(() => selectedProductDiscounts.value.reduce((sum, d) => sum + d.amount, 0));
const activeDiscount = computed(
    () => hasPromotions.value || hasProductDiscounts.value ? null : discountTiers.find((tier) => productsSubtotal.value >= tier.threshold) ?? null,
);
const nextDiscount = computed(() => {
    if (hasPromotions.value || hasProductDiscounts.value) return null;
    return [...discountTiers].reverse().find((tier) => productsSubtotal.value < tier.threshold) ?? null;
});
const customDiscount = computed(() => {
    if (hasProductDiscounts.value) return { code: [...new Set(selectedProductDiscounts.value.map((d) => d.code))].join(','), type: 'fixed' as const, value: productDiscountAmount.value };
    if (hasPromotions.value) return null;
    const code = quoteDiscountCode.value.trim();
    const value = Number.parseFloat(String(quoteDiscountValue.value).replace(',', '.'));

    if (!code || !Number.isFinite(value) || value <= 0) {
        return null;
    }

    return {
        code,
        type: quoteDiscountType.value,
        value: quoteDiscountType.value === 'percentage' ? Math.min(value, 100) : value,
    };
});
const effectiveDiscountCode = computed(() => customDiscount.value?.code ?? activeDiscount.value?.code ?? null);
const automaticDiscountAmount = (tier: DiscountTier) =>
    tier.fixedAmount ?? productsSubtotal.value * ((tier.percentage ?? 0) / 100);
const automaticDiscountLabel = (tier: DiscountTier) => {
    if (tier.fixedAmount === undefined) {
        return t('quote.discount', { percentage: tier.percentage ?? 0 });
    }

    return {
        es: `Descuento ${tier.fixedAmount} €`,
        it: `Sconto ${tier.fixedAmount} €`,
        en: `€${tier.fixedAmount} discount`,
    }[props.locale];
};
const automaticDiscountAppliedMessage = (tier: DiscountTier) => {
    if (tier.fixedAmount === undefined) {
        return t('quote.discount_applied', { percentage: tier.percentage ?? 0, code: tier.code });
    }

    return {
        es: `¡Ya tienes un descuento fijo de ${tier.fixedAmount} € aplicado!`,
        it: `Hai già uno sconto fisso di ${tier.fixedAmount} € applicato!`,
        en: `You already have a fixed €${tier.fixedAmount} discount applied!`,
    }[props.locale];
};
const automaticDiscountRemainingMessage = (tier: DiscountTier) => {
    const amount = Math.max(0, tier.threshold - productsSubtotal.value).toFixed(2);

    if (tier.fixedAmount === undefined) {
        return t('quote.discount_remaining', {
            amount,
            percentage: tier.percentage ?? 0,
            code: tier.code,
        });
    }

    return {
        es: `Añade solo ${amount} € más y obtén un descuento fijo de ${tier.fixedAmount} € en todo el pedido.`,
        it: `Aggiungi solo altri ${amount} € e ottieni uno sconto fisso di ${tier.fixedAmount} € sull’intero ordine.`,
        en: `Add just €${amount} more and get a fixed €${tier.fixedAmount} discount on the entire order.`,
    }[props.locale];
};
const discountAmount = computed(() => {
    if (customDiscount.value) {
        const amount = customDiscount.value.type === 'percentage'
            ? productsSubtotal.value * (customDiscount.value.value / 100)
            : customDiscount.value.value;

        return Math.min(productsSubtotal.value, amount);
    }

    return activeDiscount.value ? automaticDiscountAmount(activeDiscount.value) : 0;
});
const discountLabel = computed(() => {
    if (hasProductDiscounts.value) return selectedProductDiscounts.value.map((d) => `${d.code} (${d.label})`).join(' + ');
    if (customDiscount.value) {
        const value = customDiscount.value.type === 'percentage'
            ? `${customDiscount.value.value}%`
            : euroFormatter.value.format(customDiscount.value.value);

        return `${adminDiscountCopy.value.special} ${value}`;
    }

    return activeDiscount.value ? automaticDiscountLabel(activeDiscount.value) : '';
});
const onlineTotal = computed(() => productsSubtotal.value + customImportTotal.value - discountAmount.value);
const estimatedTotal = computed(() => onlineTotal.value + installationCost.value);

const usesItalianCheckout = computed(() => (props.locale === 'es' && !!props.stockSelection) || customQuoteActive.value || hasPromotions.value);
const italianCheckoutLocale = computed(() => props.locale === 'es' ? 'es' : 'it');
const localCheckoutCopy = computed(() => props.locale === 'es' ? {
    action: 'Ir al pago',
    shipping: 'Entrega incluida en el presupuesto',
    error: 'No se puede abrir el pago. Inténtalo de nuevo.',
} : {
    action: 'Vai al pagamento',
    shipping: 'Spedizione inclusa nel preventivo',
    error: 'Impossibile aprire il pagamento. Riprova.',
});
const italianCheckoutBusy = ref(false);
const italianCheckoutError = ref('');
const italianCheckoutItems = computed(() => {
    const items: Array<{ type: 'variant' | 'product'; id: number; quantity: number; import_unit_amount?: number }> = [];
    selectedScreens.value.forEach((screen) => items.push({ type: 'variant', id: screen.id, quantity: cartQuantity(`screen:${screen.id}`) }));
    selectedCameras.value.forEach((camera) => items.push({
        type: camera.variantId ? 'variant' : 'product', id: camera.variantId ?? camera.productId ?? 0, quantity: cartQuantity(`camera:${camera.key}`),
    }));
    selectedSpeakers.value.forEach((speaker) => items.push({
        type: speaker.variantId ? 'variant' : 'product', id: speaker.variantId ?? speaker.productId ?? 0, quantity: cartQuantity(`speaker:${speaker.key}`),
    }));
    selectedCustomProducts.value.filter((product) => product.category !== 'installation').forEach((product) => items.push({
        type: product.variantId ? 'variant' : 'product',
        id: product.variantId ?? product.productId,
        quantity: cartQuantity(`custom:${product.key}`),

    }));
    return items;
});
const italianCheckoutDiscount = computed(() => !hasPromotions.value && customDiscount.value ? {
    code: customDiscount.value.code,
    type: customDiscount.value.type,
    value: Math.max(1, Math.round(customDiscount.value.value * 100)),
    ...(hasProductDiscounts.value ? { items: selectedProductDiscounts.value.map((d) => ({ type: d.type, id: d.id, code: d.code, kind: d.kind, value: d.value })) } : {}),
} : null);

const checkoutLineItems = computed(() => {
    const items: Array<{ variantId: string; quantity: number }> = [];

    selectedScreens.value.forEach((screen) => {
        if (screen.shopifyVariantId) {
            items.push({
                variantId: screen.shopifyVariantId,
                quantity: cartQuantity(`screen:${screen.id}`),
            });
        }
    });

    selectedCameras.value.forEach((camera) => {
        if (camera.shopifyVariantId) {
            items.push({
                variantId: camera.shopifyVariantId,
                quantity: cartQuantity(`camera:${camera.key}`),
            });
        }
    });

    selectedSpeakers.value.forEach((speaker) => {
        if (speaker.shopifyVariantId) {
            items.push({
                variantId: speaker.shopifyVariantId,
                quantity: cartQuantity(`speaker:${speaker.key}`),
            });
        }
    });

    selectedCustomProducts.value.forEach((product) => {
        if (product.category !== 'installation' && product.shopifyVariantId) {
            items.push({ variantId: product.shopifyVariantId, quantity: cartQuantity(`custom:${product.key}`) });
        }
    });

    return items;
});

const canCheckout = computed(() => {
    if (usesItalianCheckout.value) return props.italianCheckoutEnabled === true && italianCheckoutItems.value.length > 0 && !italianCheckoutBusy.value;
    return checkoutLineItems.value.length > 0;
});

const checkoutUrl = computed(() => {
    if (!canCheckout.value) {
        return null;
    }

    if (usesItalianCheckout.value) return '/checkout';

    const cartPath = checkoutLineItems.value
        .map((item) => `${item.variantId}:${item.quantity}`)
        .join(',');
    const localePrefix = props.locale === 'es' ? '' : `/${props.locale}`;
    const parameters = new URLSearchParams();

    if (effectiveDiscountCode.value) {
        parameters.set('discount', effectiveDiscountCode.value);
    }

    const query = parameters.toString();

    return `https://www.autoradiocanario.com${localePrefix}/cart/${cartPath}${query ? `?${query}` : ''}`;
});

const statisticProduct = computed(() => {
    const screen = selectedScreens.value[0];
    if (screen) {
        const product = vehicleForScreenVariant(screen.id);
        if (product) {
            return {
                productId: product.id,
                variantId: screen.id,
                productTitle: product.title,
                variantTitle: [displayVariantTitle(screen.title), screen.color].filter(Boolean).join(' / '),
                productPrice: screen.price,
                productType: 'screen',
                vehicleSpecific: true,
            };
        }
    }

    const camera = selectedCameras.value[0];
    if (camera) {
        return {
            productId: camera.productId ?? null,
            variantId: camera.variantId ?? null,
            productTitle: camera.productTitle ?? camera.title,
            variantTitle: camera.variantTitle ?? null,
            productPrice: camera.price,
            productType: 'camera',
            vehicleSpecific: !camera.isStandard
                && Boolean(camera.brand && camera.model)
                && camera.yearFrom != null
                && camera.yearTo != null,
        };
    }

    const speaker = selectedSpeakers.value[0];
    if (speaker) {
        return {
            productId: speaker.productId ?? null,
            variantId: speaker.variantId ?? null,
            productTitle: speaker.productTitle,
            variantTitle: speaker.variantTitle ?? null,
            productPrice: speaker.price,
            productType: 'speaker',
            vehicleSpecific: Boolean(speaker.brand && speaker.model)
                && speaker.yearFrom != null
                && speaker.yearTo != null,
        };
    }

    const customProduct = selectedCustomProducts.value.find((product) => product.category !== 'installation');
    if (customProduct) {
        return {
            productId: customProduct.productId,
            variantId: customProduct.variantId,
            productTitle: customProduct.title,
            variantTitle: customProduct.variantTitle,
            productPrice: customProduct.price,
            productType: customProduct.category,
            vehicleSpecific: Boolean(customProduct.brand && customProduct.model)
                && customProduct.yearFrom != null
                && customProduct.yearTo != null,
        };
    }

    const installation = selectedInstallation.value;
    if (installation) {
        return {
            productId: installation.productId ?? null,
            variantId: installation.variantId ?? null,
            productTitle: installation.title,
            variantTitle: installation.variantTitle ?? null,
            productPrice: installation.price,
            productType: 'installation',
            vehicleSpecific: false,
        };
    }

    return null;
});

const trackConfigurationEvent = async (eventType: 'quote_downloaded' | 'checkout_clicked') => {
    const product = statisticProduct.value;
    const installationTypes = [
        selectedInstallation.value?.title,
        selectedPrecheckMethod.value === 'installer'
            ? t('installation.precheck_installer_summary')
            : null,
        ...selectedCustomProducts.value
            .filter((product) => product.category === 'installation')
            .map((product) => product.variantTitle
                ? `${product.title} — ${displayVariantTitle(product.variantTitle)}`
                : product.title),
    ].filter(Boolean).join(' + ');
    const searchParams = new URLSearchParams(window.location.search);
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 1500);

    try {
        const csrfToken = document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content;
        await fetch('/configurator/statistics', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            },
            credentials: 'same-origin',
            keepalive: true,
            signal: controller.signal,
            body: JSON.stringify({
                session_uuid: statisticSessionUuid(),
                event_type: eventType,
                brand: product?.vehicleSpecific ? selectedBrand.value : null,
                model: product?.vehicleSpecific ? selectedModel.value : null,
                year: product?.vehicleSpecific ? selectedYear.value : null,
                product_id: product?.productId ?? null,
                variant_id: product?.variantId ?? null,
                product_type: product?.productType ?? null,
                product_title: product?.productTitle ?? null,
                variant_title: product?.variantTitle ?? null,
                product_price: product?.productPrice ?? null,
                configuration_value: estimatedTotal.value,
                installation_selected: installationCost.value > 0,
                installation_type: installationTypes || null,
                camera_selected: selectedCameraKeys.value.length > 0,
                postal_code: postalCode.value || null,
                service_zone: selectedServiceZone.value ?? matchedInstallationZone.value?.name ?? null,
                language: props.locale,
                referrer: statisticReferrer(),
                utm_source: searchParams.get('utm_source'),
                utm_campaign: searchParams.get('utm_campaign'),
                device_type: window.innerWidth < 768
                    ? 'mobile'
                    : window.innerWidth < 1024
                        ? 'tablet'
                        : 'desktop',
            }),
        });
    } catch {
        // Statistics are best-effort and must never interrupt the requested action.
    } finally {
        window.clearTimeout(timeout);
    }
};

const sharedConfigurationPayload = computed<SharedConfigurationPayload | null>(() => {
    if (!hasSelectedProducts.value) return null;

    const screens = selectedScreenVariantIds.value.flatMap((variantId) => {
        const vehicle = vehicleForScreenVariant(variantId);
        const variant = vehicle?.variants
            .flatMap(screenVariantChoices)
            .find((candidate) => candidate.id === variantId);

        return vehicle && variant ? [{
            product: vehicle.handle,
            variant: variant.shopifyVariantId || String(variant.id),
        }] : [];
    });

    return {
        mode: configuratorMode.value,
        din: isUniversalMode.value ? selectedUniversalDin.value : null,
        brand: isSpecificMode.value ? selectedBrand.value : null,
        model: isSpecificMode.value ? selectedModel.value : null,
        year: isSpecificMode.value ? selectedYear.value : null,
        screens,
        cameras: selectedCameras.value.map((camera) =>
            (camera.variants?.length ?? 0) > 1 && camera.variantId
                ? `${camera.key}--variant-${camera.variantId}`
                : camera.key,
        ),
        speakers: [...selectedSpeakerKeys.value],
        customProducts: [...selectedCustomProductKeys.value],
        quantities: { ...cartQuantities.value },
        importTotal: customImportTotal.value,
        installation: selectedInstallationKey.value,
        postalCode: postalCode.value || null,
        serviceZone: selectedServiceZone.value,
        precheck: selectedPrecheckMethod.value,
    };
});

const copySharedConfigurationStatus = ref<'idle' | 'copied' | 'error'>('idle');

const createSharedConfiguration = async (reserveQuoteNumber = false): Promise<{ url: string; quoteNumber: string | null }> => {
    if (!sharedConfigurationPayload.value) {
        throw new Error('No configuration to share.');
    }

    const csrfToken = document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content;
    const response = await fetch('/configurator/shared-configurations', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            configuration: sharedConfigurationPayload.value,
            checkout: usesItalianCheckout.value ? {
                items: italianCheckoutItems.value,
                custom_discount: italianCheckoutDiscount.value,
                import_amount: Math.round(customImportTotal.value * 100),
                locale: italianCheckoutLocale.value,
            } : null,
            reserve_quote_number: reserveQuoteNumber,
        }),
    });

    if (!response.ok) throw new Error('Unable to share configuration.');

    const result = await response.json();
    if (typeof result.uuid !== 'string') throw new Error('Invalid shared configuration UUID.');

    if (usesItalianCheckout.value) {
        if (typeof result.checkout_url !== 'string') throw new Error('Invalid checkout URL.');
        if (reserveQuoteNumber && typeof result.quote_number !== 'string') throw new Error('Invalid quote number.');
        return {
            url: new URL(result.checkout_url, window.location.origin).toString(),
            quoteNumber: typeof result.quote_number === 'string' ? result.quote_number : null,
        };
    }

    const url = new URL(window.location.origin + window.location.pathname);
    url.searchParams.set('c', result.uuid);
    return { url: url.toString(), quoteNumber: null };
};

const copySharedConfigurationUrl = async () => {
    try {
        const { url: sharedUrl } = await createSharedConfiguration();

        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(sharedUrl);
        } else {
            const textArea = document.createElement('textarea');
            textArea.value = sharedUrl;
            textArea.style.position = 'fixed';
            textArea.style.opacity = '0';
            document.body.appendChild(textArea);
            textArea.select();
            document.execCommand('copy');
            textArea.remove();
        }

        copySharedConfigurationStatus.value = 'copied';
    } catch {
        copySharedConfigurationStatus.value = 'error';
    }

    window.setTimeout(() => {
        copySharedConfigurationStatus.value = 'idle';
    }, 2500);
};

const showQuoteModal = ref(false);
const quoteClientName = ref('');
const quoteClientPhone = ref('');
const quoteClientEmail = ref('');
const quoteCustomsTaxes = ref('');
const canCreateInvoice = computed(() => isAdmin.value && !isItalianStore.value && productsSubtotal.value > 0);
const invoiceMode = ref(false);
const invoiceSaving = ref(false);
let invoiceRequestId: string | undefined;
const emptyInvoice = {
    date: '', operationDate: '', order: '', quote: '', taxId: '', address: '',
    postalCode: '', city: '', province: '', country: 'España', destination: '',
    tax: '', rate: '', taxNote: '', shipping: '',
};
const invoice = reactive({ ...emptyInvoice });
const invoiceFields = [
    ['date', 'Fecha de emisión', true],
    ['operationDate', 'Fecha de operación (si es distinta)', false],
    ['order', 'N.º de pedido', false], ['quote', 'N.º de presupuesto', false],
    ['taxId', 'NIF / CIF del cliente', true], ['address', 'Domicilio fiscal', true],
    ['postalCode', 'Código postal', true], ['city', 'Municipio', true],
    ['province', 'Provincia / isla', true], ['country', 'País', true],
] as const;
const defaultInvoiceShipping = computed(() => invoice.destination === 'outside' ? 9.99 : 0);
const validInvoiceShipping = computed(() => invoice.shipping === '' || /^\d{1,6}(?:[.,]\d{1,2})?$/.test(invoice.shipping));
const invoiceShipping = computed(() => invoice.shipping && validInvoiceShipping.value
    ? Number(invoice.shipping.replace(',', '.'))
    : defaultInvoiceShipping.value);
const invoiceTotalCents = computed(() => Math.round(productsSubtotal.value * 100)
    + Math.round(customImportTotal.value * 100)
    + Math.round(invoiceShipping.value * 100)
    - Math.round(discountAmount.value * 100));
const igicExemptionNote = 'Régimen fiscal: comerciante minorista. Operación exenta de IGIC.';
const invoiceIgicExempt = computed(() => invoice.taxNote.trim() === igicExemptionNote);
const invoiceTax = computed(() => invoiceIgicExempt.value ? 'IGIC' : invoice.tax);
const invoiceRateInput = computed(() => invoiceIgicExempt.value ? '0' : invoice.rate);
const invoiceRate = computed(() => Number(invoiceRateInput.value));
const invoiceReady = computed(() => canCreateInvoice.value && quoteClientName.value.trim()
    && invoiceFields.every(([key, , required]) => !required || invoice[key].trim())
    && invoice.destination && validInvoiceShipping.value && invoiceTax.value && invoiceRateInput.value !== ''
    && Number.isFinite(invoiceRate.value) && invoiceRate.value >= 0 && invoiceRate.value <= 100
    && (invoiceRate.value > 0 || invoice.taxNote.trim()));

const quoteGenerationError = ref<string | null>(null);

const openQuoteModal = () => {
    quoteGenerationError.value = null;
    invoiceMode.value = false;
    showQuoteModal.value = true;
};

const escapeHtml = (value: string) =>
    value.replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character] ?? character);

const localeTag = computed(() => ({
    es: 'es-ES',
    it: 'it-IT',
    en: 'en-GB',
})[props.locale]);

const euroFormatter = computed(() => new Intl.NumberFormat(localeTag.value, {
    style: 'currency',
    currency: 'EUR',
}));

const nextQuoteNumber = async () => {
    const csrfToken = document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content;
    const response = await fetch('/configurator/quote-number', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        credentials: 'same-origin',
        body: '{}',
    });

    if (!response.ok) {
        throw new Error('Unable to reserve quote number.');
    }

    const result = await response.json();

    return String(result.number);
};

const requestInvoice = async (url: string, body: string): Promise<{ html: string }> => {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body,
    });
    if (response.redirected || [401, 419].includes(response.status)) {
        throw new Error('Vuelve a iniciar sesión en otra pestaña y repite el intento.');
    }
    const isJson = response.headers.get('content-type')?.includes('application/json');
    if (response.status === 422 && isJson) {
        const validation = await response.json();
        throw new Error((Object.values(validation.errors ?? {}) as string[][])[0]?.[0] ?? 'Revisa los datos de la factura.');
    }
    if (!response.ok || !isJson) throw new Error('No se pudo procesar la factura. Inténtalo de nuevo.');
    const result = await response.json();
    if (typeof result.html !== 'string') throw new Error('No se recibió el documento de la factura.');
    return result;
};

const saveInvoicePreview = async () => {
    if (!invoicePreviewBody.value || invoiceSaving.value) return;
    invoiceSaving.value = true;
    quoteGenerationError.value = null;
    try {
        const saved = await requestInvoice('/customers/invoices', invoicePreviewBody.value);
        invoicePreviewBody.value = '';
        quotePreviewHtml.value = saved.html;
        invoiceMode.value = false;
        invoiceRequestId = undefined;
        Object.assign(invoice, emptyInvoice);
    } catch (error) {
        quoteGenerationError.value = error instanceof Error ? error.message : 'No se pudo guardar la factura.';
    } finally {
        invoiceSaving.value = false;
    }
};

const editInvoicePreview = () => {
    if (!invoiceSaving.value) window.history.back();
};

const generateQuote = async (withoutClientData = false, asInvoice = false) => {
    if (invoiceSaving.value || (asInvoice && !invoiceReady.value)) return;
    if ((!withoutClientData && !quoteClientName.value.trim()) || !hasSelectedProducts.value) {
        return;
    }

    quoteGenerationError.value = null;
    let paymentLink = checkoutUrl.value;
    let quoteNumber = '';

    if (asInvoice) {
        paymentLink = '';
    } else if (usesItalianCheckout.value) {
        try {
            const shared = await createSharedConfiguration(true);
            paymentLink = shared.url;
            quoteNumber = shared.quoteNumber!;
        } catch {
            quoteGenerationError.value = t('errors.quote_number');
            return;
        }
    } else {
        try {
            quoteNumber = await nextQuoteNumber();
        } catch {
            quoteGenerationError.value = t('errors.quote_number');
            return;
        }
    }

    const quoteDate = new Intl.DateTimeFormat(localeTag.value).format(new Date());
    const clientName = withoutClientData ? '' : quoteClientName.value.trim();
    const clientPhone = withoutClientData ? '' : quoteClientPhone.value.trim();
    const clientEmail = withoutClientData ? '' : quoteClientEmail.value.trim();
    const customsTaxes = withoutClientData ? '' : quoteCustomsTaxes.value.trim();
    const vehicle = isSpecificMode.value
        ? [selectedBrand.value, displayVehicleModel(selectedModel.value), selectedYear.value].filter(Boolean).join(' ')
        : '';
    const vehicleImage = isSpecificMode.value && selectedVehicleImageUrl.value
        ? new URL(selectedVehicleImageUrl.value, window.location.origin).href
        : null;
    const items: Array<{
        code: string;
        description: string;
        quantity: number;
        price: number;
    }> = [];

    selectedScreens.value.forEach((screen) => {
        const vehicle = vehicleForScreenVariant(screen.id);
        items.push({
            code:
                screen.shopifyVariantId ||
                screen.sku ||
                vehicle?.handle ||
                'PANTALLA',
            description: `${vehicle?.title ?? t('print.screen')} — ${t('print.variant', {
                variant: [displayVariantTitle(screen.title), screen.color].filter(Boolean).join(' / '),
            })}`,
            quantity: cartQuantity(`screen:${screen.id}`),
            price: screen.price,
        });
    });

    selectedCameras.value.forEach((camera) => {
        items.push({
            code: camera.sku || camera.key,
            description: camera.title,
            quantity: cartQuantity(`camera:${camera.key}`),
            price: camera.price,
        });
    });

    selectedSpeakers.value.forEach((speaker) => {
        items.push({
            code: speaker.sku || speaker.handle,
            description: speaker.productTitle,
            quantity: cartQuantity(`speaker:${speaker.key}`),
            price: speaker.price,
        });
    });

    selectedCustomProducts.value.forEach((product) => {
        if (asInvoice && product.category === 'installation') return;
        items.push({
            code: product.sku || product.shopifyVariantId || product.key,
            description: (product.variantTitle
                ? `${product.title} — ${displayVariantTitle(product.variantTitle)}`
                : product.title) + (product.category === 'installation'
                ? ` — ${t('quote.installation_direct')}`
                : ''),
            quantity: cartQuantity(`custom:${product.key}`),
            price: product.price,
        });
    });

    if (customImportTotal.value > 0) {
        items.push({ code: '', description: customQuoteCopy.value.importTotal, quantity: 1, price: customImportTotal.value });
    }

    if (asInvoice && invoiceShipping.value > 0) {
        items.push({ code: '', description: 'Envío', quantity: 1, price: invoiceShipping.value });
    }

    if (!asInvoice && selectedInstallation.value) {
        items.push({
            code: selectedInstallation.value.sku || selectedInstallation.value.key,
            description: `${selectedInstallation.value.title} — ${t('quote.installation_direct')}`,
            quantity: cartQuantity(`installation:${selectedInstallation.value.key}`),
            price: selectedInstallation.value.price,
        });
    }

    if (!asInvoice && selectedPrecheckMethod.value === 'installer') {
        items.push({
            code: precheckProduct.value?.sku || 'PRECHECK',
            description: `${t('installation.precheck_installer_summary')} — ${t('quote.installation_direct')}`,
            quantity: cartQuantity('precheck:installer'),
            price: precheckPrice.value,
        });
    }

    if (hasProductDiscounts.value) {
        selectedProductDiscounts.value.forEach((d) => items.push({
            code: d.code,
            description: `${d.title} — ${d.code} (${d.label})`,
            quantity: 1,
            price: -d.amount,
        }));
    } else if (effectiveDiscountCode.value && discountAmount.value > 0) {
        items.push({
            code: effectiveDiscountCode.value,
            description: discountLabel.value,
            quantity: 1,
            price: asInvoice ? -Math.round(discountAmount.value * 100) / 100 : -discountAmount.value,
        });
    }

    if (asInvoice) {
        invoiceSaving.value = true;
        try {
            invoiceRequestId ??= crypto.randomUUID();
            const body = JSON.stringify({
                request_id: invoiceRequestId,
                issued_on: invoice.date,
                client_name: clientName,
                order_reference: invoice.order.trim(),
                details: {
                    operation_date: invoice.operationDate,
                    quote: invoice.quote.trim(),
                    phone: clientPhone,
                    email: clientEmail,
                    tax_id: invoice.taxId.trim(),
                    address: invoice.address.trim(),
                    postal_code: invoice.postalCode.trim(),
                    city: invoice.city.trim(),
                    province: invoice.province.trim(),
                    country: invoice.country.trim(),
                    destination: invoice.destination,
                    tax: invoiceTax.value,
                    rate: invoiceRate.value,
                    tax_note: invoice.taxNote.trim(),
                    vehicle,
                    vehicle_image: vehicleImage?.startsWith(window.location.origin + '/')
                        ? vehicleImage.slice(window.location.origin.length) : null,
                    shipping_cents: Math.round(invoiceShipping.value * 100),
                    items: items.map(({ code, description, quantity, price }) => ({
                        code, description, quantity, unit_cents: Math.round(price * 100),
                    })),
                },
            });
            const preview = await requestInvoice('/customers/invoices/preview', body);
            invoicePreviewBody.value = body;
            showQuotePreview(preview.html);
        } catch (error) {
            quoteGenerationError.value = error instanceof Error ? error.message : 'No se pudo generar la vista previa.';
        } finally {
            invoiceSaving.value = false;
        }
        return;
    }

    const rows = items.map((item) => `
        <tr>
            <td>${escapeHtml(item.description)}</td>
            <td class="center">${item.quantity}</td>
            <td class="money">${euroFormatter.value.format(item.price)}</td>
            <td class="money">${euroFormatter.value.format(item.price * item.quantity)}</td>
        </tr>
    `).join('');
    const includedItems = items
        .filter((item) => item.price >= 0)
        .map((item) => `<li>${escapeHtml(item.description)}</li>`);
    const additionalInclude = customQuoteActive.value ? quoteAdditionalInclude.value.trim() : '';
    if (additionalInclude) {
        includedItems.push(`<li>${escapeHtml(additionalInclude).replace(/\r\n?|\n/g, '<br>')}</li>`);
    }
    const includedItemsHtml = includedItems
        .join('');
    const checkoutLink = paymentLink
        ? `<div class="checkout"><strong>${escapeHtml(t('print.purchase_link'))}:</strong><br><a href="${escapeHtml(paymentLink)}">${escapeHtml(paymentLink)}</a><p class="purchase-authorization">${escapeHtml(t('print.purchase_authorization'))}</p></div>`
        : '';

    const { renderQuoteDocument } = await import('@/lib/quoteDocument');
    const html = renderQuoteDocument({
        locale: props.locale,
        reference: escapeHtml(quoteNumber),
        document_title: escapeHtml(t('print.document_title')),
        issuer_address: '<p>Avenida Mencey 49</p><p>35120 Mogán (Las Palmas)</p>',
        logo_width: isItalianStore.value ? '106px' : '95px',
        logo_height: isItalianStore.value ? '77px' : '68px',
        logo_fit: isItalianStore.value ? 'cover' : 'contain',
        mobile_logo_width: isItalianStore.value ? '78px' : '70px',
        mobile_logo_height: isItalianStore.value ? '58px' : '52px',
        print_button: escapeHtml(props.locale === 'es' ? 'Imprimir o guardar PDF' : props.locale === 'it' ? 'Stampa o salva PDF' : 'Print or save PDF'),
        origin: window.location.origin,
        logo_path: brandLogoUrl.value,
        business_name: isItalianStore.value ? 'AUTORADIOITALIANO' : 'AUTORADIOCANARIO',
        tagline: escapeHtml(t('print.tagline')),
        quote_title: escapeHtml(t('quote.title')),
        number_label: escapeHtml(t('print.number')),
        vehicle_image: vehicleImage ? `
        <div class="vehicle-band">
            <img src="${escapeHtml(vehicleImage)}" alt="${escapeHtml(vehicle)}">
        </div>
    ` : '',
        client_label: escapeHtml(t('print.client')),
        client_name: clientName ? `<p><strong>${escapeHtml(clientName)}</strong></p>` : '',
        client_phone: clientPhone ? `<p>${escapeHtml(t('print.phone'))}: ${escapeHtml(clientPhone)}</p>` : '',
        client_email: clientEmail ? `<p>${escapeHtml(t('print.email'))}: ${escapeHtml(clientEmail)}</p>` : '',
        vehicle_label: escapeHtml(t('print.vehicle')),
        vehicle: escapeHtml(vehicle || (isUniversalMode.value ? t('mode.universal_title') : t('print.not_specified'))),
        issuer_heading: `<h2>${escapeHtml(t('print.issued_by'))}:</h2><p><strong>${isItalianStore.value ? 'AUTORADIOITALIANO' : 'AUTORADIOCANARIO'}</strong></p>`,
        email: escapeHtml(footerContact.value.email),
        phone: escapeHtml(footerContact.value.phone),
        date_label: escapeHtml(t('print.date')),
        date: escapeHtml(quoteDate),
        description_label: escapeHtml(t('print.description')),
        quantity_label: escapeHtml(t('print.quantity')),
        unit_price_label: escapeHtml(t('print.unit_price')),
        amount_label: escapeHtml(t('print.amount')),
        rows: rows,
        includes_label: escapeHtml(t('print.includes')),
        included_items: includedItemsHtml,
        customs_notes: customsTaxes ? `
            <div class="customs-taxes">
                <h3>${escapeHtml(t('quote_form.customs_taxes'))}</h3>
                <p>${escapeHtml(customsTaxes)}</p>
            </div>
        ` : '',
        service_notice: escapeHtml(t('quote.service_amount_notice')),
        installation_notice: installationCost.value > 0 ? `<p class="direct-notice">${escapeHtml(t('quote.installation_payment_notice'))}</p>` : '',
        checkout_link: checkoutLink,
        products_label: escapeHtml(t('quote.products_online')),
        products_total: euroFormatter.value.format(productsSubtotal.value),
        discount_row: discountAmount.value > 0 ? `<div class="total-row"><div>${escapeHtml(discountLabel.value)}</div><div class="amount">−${euroFormatter.value.format(discountAmount.value)}</div></div>` : '',
        installation_row: installationCost.value > 0 ? `<div class="total-row"><div>${escapeHtml(t('quote.installation_direct'))}</div><div class="amount">${euroFormatter.value.format(installationCost.value)}</div></div>` : '',
        import_row: customImportTotal.value > 0 ? `<div class="total-row"><div>${escapeHtml(customQuoteCopy.value.importTotal)}</div><div class="amount">${euroFormatter.value.format(customImportTotal.value)}</div></div>` : '',
        estimated_label: escapeHtml(t('quote.estimated_total')),
        estimated_total: euroFormatter.value.format(estimatedTotal.value),
        online_label: escapeHtml(t('quote.online_total')),
        online_total: euroFormatter.value.format(onlineTotal.value),
        shipping_notice: escapeHtml(t('quote.home_delivery')),
        footer_email: escapeHtml(footerContact.value.email.toLocaleUpperCase()),
        domain: isItalianStore.value ? 'AUTORADIOITALIANO.IT' : 'WWW.AUTORADIOCANARIO.COM',
    });
    showQuotePreview(html);
};

const showQuotePreview = (html: string) => {
    quotePreviewHtml.value = html;
    window.history.pushState({ autoradioQuote: true }, '', window.location.href);
    showQuoteModal.value = false;
};

const downloadQuote = async () => {
    openSteps.value = [];
    await trackConfigurationEvent('quote_downloaded');
    await generateQuote(true);
};

watch(
    checkoutUrl,
    (nextUrl) => {
        if (nextUrl) {
            console.log('[Configurator] checkout URL:', nextUrl);
        }
    },
    { immediate: true },
);

const checkoutConsentAccepted = ref(false);
const showCheckoutConsentWarning = ref(false);
const checkoutConsentAttention = ref(false);
let checkoutConsentAttentionTimer: number | null = null;

const dismissCheckoutConsentWarning = async () => {
    showCheckoutConsentWarning.value = false;
    checkoutConsentAttention.value = true;
    await nextTick();
    (showCart.value ? cartCheckoutConsentSection.value : checkoutConsentSection.value)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (checkoutConsentAttentionTimer !== null) window.clearTimeout(checkoutConsentAttentionTimer);
    checkoutConsentAttentionTimer = window.setTimeout(() => {
        checkoutConsentAttention.value = false;
        checkoutConsentAttentionTimer = null;
    }, 3500);
};
onBeforeUnmount(() => {
    if (checkoutConsentAttentionTimer !== null) window.clearTimeout(checkoutConsentAttentionTimer);
});

const goToCheckout = async () => {
    if (!checkoutUrl.value) {
        return;
    }

    if (usesItalianCheckout.value) {
        if (italianCheckoutBusy.value) return;
        italianCheckoutError.value = '';
        persistConfiguratorState();
        italianCheckoutBusy.value = true;
        router.post('/checkout', {
            stock_offer: !!props.stockSelection,
            items: italianCheckoutItems.value,
            custom_discount: italianCheckoutDiscount.value,
            import_amount: Math.round(customImportTotal.value * 100),
            locale: italianCheckoutLocale.value,
        }, {
            onError: (errors) => { italianCheckoutError.value = Object.values(errors)[0] || localCheckoutCopy.value.error; },
            onFinish: () => { italianCheckoutBusy.value = false; },
        });
        return;
    }

    if (!checkoutConsentAccepted.value) {
        showCheckoutConsentWarning.value = true;
        return;
    }

    await trackConfigurationEvent('checkout_clicked');
    window.location.href = checkoutUrl.value;
};

watch(checkoutConsentAccepted, (accepted) => {
    if (accepted) {
        showCheckoutConsentWarning.value = false;
        checkoutConsentAttention.value = false;
        openSteps.value = [];
    }
});

watch(
    models,
    (nextModels) => {
        if (
            selectedModel.value !== null &&
            !nextModels.includes(selectedModel.value)
        ) {
            selectedModel.value = null;
        }
    },
    { immediate: true },
);

watch(selectedBrand, (nextBrand, previousBrand) => {
    if (previousBrand !== null && nextBrand !== previousBrand) {
        selectedYear.value = null;
        selectedScreenVariantIds.value = [];
        selectedCameraKeys.value = [];
        selectedSpeakerCategory.value = '';
        selectedSpeakerSizeByCategory.value = {};
        selectedSpeakerKeys.value = [];
        selectedCustomProductKeys.value = [];
        selectedInstallationKey.value = null;
        installationRequested.value = false;
        selectedServiceZone.value = null;
        selectedPrecheckMethod.value = null;
        postalCode.value = '';
        checkedPostalCode.value = null;
        resolvedInstallationArea.value = null;
        postalCodeError.value = null;
        openSteps.value = ['vehicle'];
    }

    selectedModel.value = null;
});

watch(selectedYear, () => {
    selectedModel.value = null;
});

watch(hasSelectedProducts, (hasProducts) => {
    if (hasProducts) return;

    installationRequested.value = false;
    selectedInstallationKey.value = null;
    selectedServiceZone.value = null;
    selectedPrecheckMethod.value = null;
    openSteps.value = openSteps.value.filter((step) => step !== 'installation');
});

watch(postalCode, (nextPostalCode) => {
    if (nextPostalCode !== checkedPostalCode.value) {
        checkedPostalCode.value = null;
        resolvedInstallationArea.value = null;
        postalCodeError.value = null;
        selectedServiceZone.value = null;
        selectedPrecheckMethod.value = null;
        selectedInstallationKey.value = null;
    }
});

watch(
    visibleCameraOptions,
    (nextOptions) => {
        const visibleKeys = new Set(nextOptions.map((option) => option.key));
        selectedCameraKeys.value = selectedCameraKeys.value.filter((key) =>
            visibleKeys.has(key),
        );
    },
    { immediate: true },
);

watch(
    visibleInstallationOptions,
    (nextOptions) => {
        if (!nextOptions.some((option) => option.key === selectedInstallationKey.value)) {
            selectedInstallationKey.value = null;
        }
    },
    { immediate: true },
);

watch(
    compatibleVehicles,
    () => {
        const availableVariantIds = new Set(
            allScreenVehicles.value.flatMap((vehicle) =>
                vehicle.variants.flatMap((variant) => screenVariantChoices(variant).map((choice) => choice.id)),
            ),
        );
        selectedScreenVariantIds.value = selectedScreenVariantIds.value.filter((variantId) =>
            availableVariantIds.has(variantId),
        );
    },
    { immediate: true },
);

watch(
    selectedScreens,
    (screens) => {
        if (screens.length > 0 && !openSteps.value.includes('screen')) {
            openSteps.value = [...openSteps.value, 'screen'];
        }
    },
    { immediate: true },
);
</script>

<template>
    <MobileVehiclePicker
        ref="mobileVehiclePicker"
        :value="{ brand: selectedBrand, model: selectedModel, year: selectedYear }"
        :entries="mobileVehicleEntries"
        :locale="props.locale"
        :brand-image="brandImageUrl"
        :display-model="displayVehicleModel"
        :missing-labels="[t('vehicle.brand_not_found'), t('vehicle.model_not_found'), t('vehicle.year_not_found')]"
        @complete="completeMobileVehicle"
        @missing="missingMobileVehicle"
    />
    <Head :title="props.homeBeta ? 'Autoradio Italiano · Home' : t('page_title')" />
    <div v-if="invoicePreviewBody" class="fixed inset-0 z-[120] flex flex-col bg-white print:hidden">
        <div class="flex flex-wrap items-center gap-2 border-b bg-neutral-100 p-3 text-neutral-950">
            <button type="button" :disabled="invoiceSaving" class="rounded-lg border border-neutral-400 px-3 py-2 text-sm disabled:opacity-40" @click="editInvoicePreview">Modificar datos</button>
            <button type="button" :disabled="invoiceSaving" class="rounded-lg bg-amber-400 px-3 py-2 text-sm font-semibold disabled:opacity-40" @click="saveInvoicePreview">
                {{ invoiceSaving ? 'Guardando…' : 'Confirmar y guardar factura' }}
            </button>
            <p v-if="quoteGenerationError" role="alert" class="text-sm text-red-700">{{ quoteGenerationError }}</p>
        </div>
        <iframe :srcdoc="quotePreviewHtml" title="Borrador de factura" class="min-h-0 w-full flex-1 border-0" />
    </div>
    <iframe v-else-if="quotePreviewHtml" ref="quotePreviewFrame" :srcdoc="quotePreviewHtml" :title="t('print.document_title')" class="fixed inset-0 z-[120] h-dvh w-full border-0 bg-white" />
    <Teleport to="body">
        <div v-if="quotePreviewHtml" ref="quotePrintDocument" class="quote-print-document" :class="{ 'invoice-draft-print': invoicePreviewBody }" :lang="locale" />
    </Teleport>

    <div
        v-if="zoomedImage"
        class="fixed inset-0 z-[110] flex cursor-zoom-out items-center justify-center bg-black/90 p-4 backdrop-blur-sm sm:p-8"
        role="dialog"
        aria-modal="true"
        :aria-label="zoomedImage.alt"
        @click="closeImageZoom"
    >
        <img
            :src="zoomedImage.src"
            :alt="zoomedImage.alt"
            class="max-h-full max-w-full rounded-xl object-contain shadow-2xl"
        />
        <span class="absolute right-5 top-4 text-3xl text-white/70" aria-hidden="true">✕</span>
    </div>

    <main v-if="selectedProductView" class="min-h-screen w-full overflow-x-hidden bg-[#121212] pb-20 text-white">
        <div class="mx-auto w-full max-w-3xl px-3 py-4 sm:px-6 sm:py-8">
            <p v-if="selectedProductView.loading" class="py-16 text-center text-neutral-400">…</p>
            <div v-else-if="selectedProductView.error" class="rounded-xl border border-red-500/50 bg-red-500/10 p-5 text-red-300">
                {{ selectedProductView.error }}
            </div>
            <article v-else-if="selectedProductView.details" class="grid gap-6">
                <h1 class="text-2xl font-bold leading-tight text-white sm:text-3xl">
                    {{ selectedProductView.details.title }}
                </h1>
                <ProductSheetLink :product-id="selectedProductView.productId" />

                <section class="relative min-w-0" :aria-label="selectedProductView.details.title">
                    <div
                        v-if="selectedProductView.details.images.length"
                        ref="productDetailsScroll"
                        class="product-details-carousel"
                        @scroll.passive="updateProductDetailsImageIndex"
                    >
                        <button v-for="(image, index) in selectedProductView.details.images" :key="`${index}-${image}`" type="button" class="product-details-slide cursor-zoom-in" :aria-label="`${t('vehicle.zoom')}: ${selectedProductView.details.title} ${index + 1}`" @click="openImageZoom(image, `${selectedProductView.details.title} ${index + 1}`)">
                            <img :src="image" :alt="`${selectedProductView.details.title} ${index + 1}`" loading="lazy" decoding="async" />
                        </button>
                    </div>
                    <div v-else class="flex min-h-64 items-center justify-center rounded-xl border border-neutral-800 bg-black text-neutral-500">
                        {{ t('vehicle.image_unavailable') }}
                    </div>
                    <template v-if="selectedProductView.details.images.length">
                        <button type="button" class="product-carousel-arrow left-2" :disabled="productDetailsImageIndex === 0" :aria-label="productDetailsCopy.previous" @click="moveProductDetailsImage(-1)">‹</button>
                        <button type="button" class="product-carousel-arrow right-2" :disabled="productDetailsImageIndex >= selectedProductView.details.images.length - 1" :aria-label="productDetailsCopy.next" @click="moveProductDetailsImage(1)">›</button>
                        <p class="mt-2 text-center text-sm font-semibold text-neutral-300" aria-live="polite">
                            {{ productDetailsImageIndex + 1 }}/{{ selectedProductView.details.images.length }}
                        </p>
                    </template>
                </section>

                <section class="min-w-0 rounded-xl border border-neutral-800 bg-neutral-900 p-4 sm:p-6">
                    <h2 class="mb-4 text-xl font-bold text-white">{{ productDetailsCopy.description }}</h2>
                    <div v-if="selectedProductView.details.bodyHtml" class="body-html" @click="zoomProductDescriptionImage" v-html="selectedProductView.details.bodyHtml"></div>
                    <p v-else class="text-neutral-400">{{ productDetailsCopy.unavailable }}</p>
                </section>
            </article>
        </div>
        <div class="fixed inset-x-0 bottom-0 z-50 bg-[#121212]/95 p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-[0_-12px_30px_rgba(0,0,0,0.55)] backdrop-blur">
            <button
                type="button"
                class="mx-auto flex h-12 w-full max-w-3xl items-center justify-center rounded-xl bg-[#334fb4] text-white transition hover:bg-[#405dc7] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white active:scale-[0.99]"
                :aria-label="productDetailsCopy.back"
                :title="productDetailsCopy.back"
                @click="closeProductDetails"
            >
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg>
            </button>
        </div>
    </main>

    <div v-else class="min-h-screen w-full max-w-full overflow-x-clip bg-[#121212] text-white">
        <ItalianStoreHeader v-if="isItalianStore" :cart-count="cartItemCount" @cart="props.homeBeta ? router.visit('/configurator?lang=it&cart=1') : showCart = true" />
        <header v-else class="border-b border-neutral-800 bg-[#121212]">
            <div class="bg-[#334fb4] text-white">
                <div class="mx-auto grid h-12 max-w-7xl grid-cols-[1fr_auto_1fr] items-center px-4 sm:px-6 lg:px-8">
                    <div class="hidden items-center gap-5 sm:flex">
                        <a
                            href="https://www.facebook.com/autoradiocanario"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Facebook"
                            class="transition hover:text-amber-300"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M22 12.06C22 6.5 17.52 2 12 2S2 6.5 2 12.06c0 5.02 3.66 9.18 8.44 9.94v-7.03H7.9v-2.91h2.54V9.85c0-2.52 1.5-3.91 3.77-3.91 1.09 0 2.23.2 2.23.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.57v1.89h2.77l-.44 2.91h-2.33V22C18.34 21.24 22 17.08 22 12.06Z"/>
                            </svg>
                        </a>
                        <a
                            href="https://www.instagram.com/autoradiocanario/"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Instagram"
                            class="transition hover:text-amber-300"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="3" width="18" height="18" rx="5"/>
                                <circle cx="12" cy="12" r="4"/>
                                <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
                            </svg>
                        </a>
                    </div>
                    <div class="col-start-2 flex items-center text-center text-[11px] font-semibold tracking-[0.12em] sm:text-xs">
                        <span>{{ headerCopy.announcement }}</span>
                    </div>
                </div>
            </div>

            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="relative grid h-24 grid-cols-[1fr_auto_1fr] items-center gap-5 lg:flex lg:justify-between">
                    <HeaderSnow />
                    <button
                        type="button"
                        class="col-start-1 justify-self-start rounded-md p-2 transition hover:bg-white/10 lg:hidden"
                        :aria-expanded="mobileHeaderOpen"
                        aria-controls="mobile-store-navigation"
                        @click="mobileHeaderOpen = !mobileHeaderOpen"
                    >
                        <span class="sr-only">Menu</span>
                        <svg v-if="!mobileHeaderOpen" class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <path d="M4 7h16M4 12h16M4 17h16"/>
                        </svg>
                        <svg v-else class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18"/>
                        </svg>
                    </button>

                    <a :href="homeUrl" aria-label="AutoradioCanario Home" class="col-start-2 shrink-0 justify-self-center lg:col-auto">
                        <img
                            :src="brandLogoUrl"
                            alt="AutoradioCanario"
                            :class="isItalianStore ? 'h-[90px] w-36 object-cover' : 'h-16 w-24 object-contain'"
                        />
                    </a>

                    <nav class="hidden flex-1 items-center gap-8 pl-4 text-sm lg:flex">
                        <a :href="homeUrl" class="border-b border-white pb-1 transition hover:text-amber-400">
                            {{ headerCopy.home }}
                        </a>
                        <a :href="headerContactUrl" class="transition hover:text-amber-400">
                            {{ headerCopy.contact }}
                        </a>
                        <a href="https://www.autoradiocanario.com/pages/quienes-somos" class="transition hover:text-amber-400">
                            {{ headerCopy.about }}
                        </a>
                    </nav>

                    <a v-if="props.homeBeta" :href="footerContact.whatsappUrl" aria-label="Contattaci su WhatsApp" class="col-start-3 justify-self-end rounded-full p-2 text-[#25d366] transition hover:bg-emerald-500/10 lg:order-last">
                        <svg class="h-9 w-9 sm:h-11 sm:w-11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.52 3.48A11.91 11.91 0 0 0 12.04 0C5.43 0 .05 5.38.05 11.99c0 2.11.55 4.17 1.6 5.99L0 24l6.16-1.62a12 12 0 0 0 5.87 1.5h.01c6.6 0 11.98-5.38 11.98-11.99 0-3.2-1.25-6.22-3.5-8.41ZM12.04 21.86a9.94 9.94 0 0 1-5.07-1.39l-.36-.21-3.65.96.97-3.56-.23-.37a9.9 9.9 0 0 1-1.52-5.3c0-5.5 4.47-9.98 9.98-9.98a9.9 9.9 0 0 1 7.05 2.93 9.9 9.9 0 0 1 2.91 7.06c0 5.5-4.48 9.98-9.98 9.98Zm5.48-7.47c-.3-.15-1.77-.87-2.05-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.14-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.11 3.22 5.11 4.51.71.31 1.27.49 1.7.63.72.23 1.37.2 1.88.12.57-.08 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35Z" /></svg>
                    </a>

                    <div class="ml-auto hidden items-center gap-4 lg:flex">
                        <label class="sr-only" for="header-language">Language</label>
                        <select
                            id="header-language"
                            :value="locale"
                            class="cursor-pointer border-0 bg-[#121212] py-2 pl-2 pr-7 text-sm text-white outline-none ring-0 focus:ring-0"
                            @change="changeHeaderLanguage"
                        >
                            <option value="es">Español</option>
                            <option value="en">English</option>
                            <option value="it">Italiano</option>
                        </select>

                        <button v-if="usesItalianCheckout" type="button" :disabled="!canCheckout" :aria-label="localCheckoutCopy.action" class="rounded-md p-2 transition hover:bg-white/10 hover:text-amber-400 disabled:opacity-50" @click="goToCheckout">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path d="M6.7 8.5h10.6l.75 11H5.95l.75-11Z"/>
                                <path d="M9 9V6.5a3 3 0 0 1 6 0V9"/>
                            </svg>
                        </button>
                        <a v-else
                            :href="storefrontUrl('/cart')"
                            :aria-label="t('actions.checkout')"
                            class="rounded-md p-2 transition hover:bg-white/10 hover:text-amber-400"
                        >
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path d="M6.7 8.5h10.6l.75 11H5.95l.75-11Z"/>
                                <path d="M9 9V6.5a3 3 0 0 1 6 0V9"/>
                            </svg>
                        </a>

                    </div>
                </div>

                <nav
                    v-if="mobileHeaderOpen"
                    id="mobile-store-navigation"
                    class="grid gap-1 border-t border-neutral-800 pb-4 pt-3 text-sm lg:hidden"
                >
                    <a :href="homeUrl" class="rounded-lg px-3 py-3 hover:bg-white/5 hover:text-amber-400">
                        {{ headerCopy.home }}
                    </a>
                    <a :href="headerContactUrl" class="rounded-lg px-3 py-3 hover:bg-white/5 hover:text-amber-400">
                        {{ headerCopy.contact }}
                    </a>
                    <a href="https://www.autoradiocanario.com/pages/quienes-somos" class="rounded-lg px-3 py-3 hover:bg-white/5 hover:text-amber-400">
                        {{ headerCopy.about }}
                    </a>
                </nav>
            </div>
        </header>

        <HomeBetaContent v-if="props.homeBeta" :products="props.stockProducts ?? []" @select="(product) => router.visit(`/configurator?lang=it&stock=${product.id}`)" />
        <main v-else-if="configuratorMode === null" class="mx-auto flex min-h-[calc(100vh-12rem)] max-w-5xl items-center px-4 py-12 sm:px-6 lg:px-8">
            <div class="w-full text-center">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-amber-400 sm:text-sm">{{ t('mode.eyebrow') }}</p>
                <h1 class="mx-auto mt-3 max-w-3xl text-3xl font-semibold tracking-tight sm:text-5xl">{{ t('mode.title') }}</h1>
                <p class="mx-auto mt-4 max-w-2xl text-sm leading-6 text-neutral-400 sm:text-base">{{ t('mode.description') }}</p>
                <div class="mode-paths mx-auto mt-10 max-w-4xl">
                    <button type="button" class="mode-path" @click="setConfiguratorMode('specific')">
                        <img src="/images/home-beta/per-marca.webp" alt="" />
                        <span class="mode-path-shade"></span>
                        <span class="mode-path-content"><span><span class="mode-path-title">{{ props.locale === 'es' ? 'Por marca' : t('mode.specific_title') }}</span><span class="mode-path-description">{{ props.locale === 'es' ? 'Elige tu coche' : t('mode.specific_description') }}</span></span><span aria-hidden="true" class="mode-path-arrow">›</span></span>
                    </button>
                    <button type="button" class="mode-path" @click="setConfiguratorMode('universal')">
                        <img src="/images/home-beta/universali.webp" alt="" />
                        <span class="mode-path-shade"></span>
                        <span class="mode-path-content"><span><span class="mode-path-title">{{ props.locale === 'es' ? 'Universales' : t('mode.universal_title') }}</span><span class="mode-path-description">{{ props.locale === 'es' ? 'Soluciones para cualquier coche' : t('mode.universal_description') }}</span></span><span aria-hidden="true" class="mode-path-arrow">›</span></span>
                    </button>
                </div>
            </div>
        </main>

        <div v-else class="mx-auto max-w-7xl px-4 py-8 pb-28 sm:px-6 lg:px-8 lg:pb-8">
            <section v-if="stockNeedsChoices && stockChoice" id="stock-product-choice" class="mb-8 rounded-xl border border-neutral-700 p-6">
                <img v-if="stockChoice.image" :src="stockChoice.image" :alt="stockChoice.title" class="h-48 w-full object-contain" />
                <h2 class="mt-4 text-xl font-semibold">{{ stockChoice.title }}</h2>
                <ProductSheetLink :product-id="stockChoice.productId" />
                <label class="mt-4 block text-sm">Variante<select v-model="stockChoiceKey" class="mt-2 block w-full rounded-lg border border-neutral-600 bg-neutral-900 p-3"><option v-for="choice in props.stockChoices" :key="choice.key" :value="choice.key">{{ choice.variantTitle || choice.title }} · {{ euroFormatter.format(choice.price) }}</option></select></label>
                <p class="mt-3 text-lg"><PromotionPrice :price="stockChoice.price" :percentage="promotionForProduct(stockChoice.productId, stockChoice.variantId)?.discountPercent" :christmas-discount-cents="promotionForProduct(stockChoice.productId, stockChoice.variantId)?.christmasDiscountCents" :locale="props.locale" /></p>
                <button type="button" class="mt-4 rounded-lg bg-emerald-600 px-5 py-3 font-semibold" @click="addStockChoice">Aggiungi al carrello</button>
            </section>
            <div class="mb-8">
                <div v-if="isAdmin" class="mb-8 grid w-full grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    <button
                        type="button"
                        class="inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-amber-400 bg-transparent px-5 text-sm font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black"
                        @click="startCustomQuote"
                    >
                        {{ customQuoteCopy.button }}
                    </button>
                    <button
                        type="button"
                        :disabled="!hasSelectedProducts"
                        class="inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-amber-400 bg-transparent px-5 text-sm font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-amber-400"
                        @click="openQuoteModal()"
                    >
                        {{ isItalianStore ? t('actions.create_quote') : 'Crear presupuesto/factura' }}
                    </button>
                    <button
                        type="button"
                        :disabled="!sharedConfigurationPayload"
                        class="inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-amber-400 bg-transparent px-5 text-sm font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-amber-400"
                        @click="copySharedConfigurationUrl"
                    >
                        {{ copySharedConfigurationStatus === 'copied' ? t('actions.copied') : copySharedConfigurationStatus === 'error' ? t('actions.copy_failed') : t('actions.copy_quote_link') }}
                    </button>
                    <a
                        href="/dashboard"
                        class="inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-red-600 bg-red-600 px-5 text-sm font-semibold text-white transition hover:border-red-500 hover:bg-red-500"
                    >
                        {{ t('admin.dashboard') }}
                    </a>
                </div>

                <div class="mb-7 flex justify-center sm:justify-start">
                    <div class="inline-grid grid-cols-2 rounded-xl border border-neutral-700 bg-neutral-950 p-1" role="group" :aria-label="t('mode.switch_label')">
                        <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition sm:px-5 sm:text-sm" :class="isSpecificMode ? 'bg-amber-400 text-black' : 'text-neutral-300 hover:bg-neutral-800'" @click="setConfiguratorMode('specific')">{{ t('mode.specific_short') }}</button>
                        <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition sm:px-5 sm:text-sm" :class="isUniversalMode ? 'bg-amber-400 text-black' : 'text-neutral-300 hover:bg-neutral-800'" @click="setConfiguratorMode('universal')">{{ t('mode.universal_short') }}</button>
                    </div>
                </div>

                <div class="mx-auto text-center sm:mx-0 sm:text-left">
                    <p class="text-xs font-medium uppercase tracking-[0.2em] text-amber-400 sm:text-sm sm:tracking-[0.24em]">
                        {{ t('intro.eyebrow') }}
                    </p>
                    <h1 class="mx-auto mt-2 max-w-sm text-3xl font-semibold leading-tight tracking-tight sm:mx-0 sm:mt-3 sm:max-w-none sm:text-4xl">
                        {{ t('intro.title') }}
                    </h1>
                    <p class="mx-auto mt-2 max-w-sm text-sm leading-5 text-neutral-400 sm:mx-0 sm:mt-3 sm:max-w-3xl sm:text-base sm:leading-normal">
                        {{ t('intro.description') }}
                    </p>
                    <div class="mx-auto mt-4 w-64 max-w-full sm:mx-0 sm:w-full sm:max-w-[508px]">
                        <div class="relative">
                            <label for="customer-budget" class="sr-only">{{ t('budget.label') }}</label>
                            <input
                                id="customer-budget"
                                v-model="customerBudget"
                                type="text"
                                inputmode="decimal"
                                class="min-h-12 w-full rounded-lg border px-4 py-3 pr-11 text-lg font-semibold outline-none transition placeholder:text-sm placeholder:font-normal"
                                :class="normalizedBudget !== null
                                    ? 'border-emerald-400/60 bg-emerald-400/10 text-emerald-300 placeholder:text-emerald-200/60 focus:border-emerald-400'
                                    : 'border-amber-300/60 bg-amber-300/10 text-amber-200 placeholder:text-amber-200/70 focus:border-amber-300'"
                                :placeholder="t('budget.placeholder')"
                            />
                            <span
                                class="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-lg font-bold"
                                :class="normalizedBudget !== null ? 'text-emerald-400' : 'text-amber-300'"
                            >€</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <section class="min-w-0 max-w-full rounded-2xl border border-neutral-800 bg-neutral-900/80 p-6">
                    <div
                        v-if="!customQuoteActive && isSpecificMode && selectedBrand && selectedModel && selectedYear"
                        id="mobile-vehicle-marker"
                        class="mb-6 scroll-mt-2 overflow-hidden rounded-xl border border-neutral-700 bg-[#121212] lg:hidden"
                    >
                        <div class="flex min-w-0 items-center justify-center gap-2 border-b border-neutral-800 px-3 py-3">
                            <img
                                v-if="selectedBrandImageUrl && failedBrandImage !== selectedBrandImageUrl"
                                :src="selectedBrandImageUrl"
                                :alt="selectedBrand"
                                loading="lazy"
                                decoding="async"
                                class="h-10 w-16 shrink-0 object-contain"
                                @error="failedBrandImage = selectedBrandImageUrl"
                            />
                            <span class="shrink-0 text-xs font-medium uppercase tracking-wider text-neutral-500">{{ selectedBrand }}</span>
                            <span class="min-w-0 truncate text-lg font-bold text-white">{{ displayVehicleModel(selectedModel) }}</span>
                            <span class="shrink-0 text-sm text-neutral-400">{{ selectedYear }}</span>
                        </div>
                        <button type="button" class="mx-auto my-3 block rounded-lg border border-amber-400 px-4 py-3 font-semibold text-amber-400" @click="mobileVehiclePicker?.open()">Cambiar vehículo</button>
                        <button
                            v-if="selectedVehicleImageUrl && failedVehicleImage !== selectedVehicleImageUrl"
                            type="button"
                            class="flex h-52 w-full items-center justify-center p-3"
                            :aria-label="t('vehicle.zoom')"
                            @click="openImageZoom(selectedVehicleImageUrl, `${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`)"
                        >
                            <img
                                :src="selectedVehicleImageUrl"
                                :alt="`${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`"
                                loading="lazy"
                                decoding="async"
                                class="h-full w-full object-contain"
                                @error="failedVehicleImage = selectedVehicleImageUrl"
                            />
                        </button>
                    </div>
                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-6">
                        <button v-if="!customQuoteActive && isSpecificMode" type="button" :class="mainStepButtonClass('vehicle')" @click="openVehicleSelection">
                            <span class="step-context-label">{{ stepContextLabel('vehicle') }}</span>
                            <span class="block max-w-full truncate whitespace-nowrap" :class="selectedBrand ? 'normal-case' : 'uppercase'">{{ selectedBrand ? vehicleStepTitle : `+ ${stepContextLabel('vehicle')}` }}</span>
                            <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 stroke-current transition-transform" :class="openSteps.includes('vehicle') ? '' : 'rotate-180'" aria-hidden="true">
                                <path d="m5 15 7-7 7 7" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <div v-if="(!mobileVehicleViewport || props.stockSelection) && !customQuoteActive && isSpecificMode && openSteps.includes('vehicle')">

                        <div
                            class="grid gap-4"
                            :class="selectedBrand ? 'md:grid-cols-[1fr_220px]' : ''"
                        >
                            <div>
                                <button id="vehicle-brand" type="button" aria-haspopup="dialog" class="vehicle-option-select mobile-vehicle-select flex w-full items-center rounded-lg border px-4 py-3 text-base outline-none transition sm:text-sm" :class="selectedBrand ? 'vehicle-select-complete border-emerald-400/60 bg-emerald-400/10 text-emerald-400' : 'vehicle-select-pending border-red-500/60 bg-red-500/10 text-red-300'" @click="mobileVehiclePicker?.open()">
                                    <span class="w-16 shrink-0"><img v-if="selectedBrandImageUrl" :src="selectedBrandImageUrl" alt="" class="h-10 w-16 object-contain" /></span><span class="flex-1 text-center">{{ selectedBrand || t('fields.select_brand') }}</span><span class="w-16 shrink-0 text-right" aria-hidden="true">⌄</span>
                                </button>
                            </div>

                            <div v-if="selectedBrand">
                                <select
                                    id="vehicle-year"
                                    v-model="selectedYear"
                                    class="vehicle-option-select mobile-vehicle-select w-full rounded-lg border px-4 py-3 text-base outline-none transition sm:text-sm"
                                    :class="selectedYear !== null ? 'vehicle-select-complete border-emerald-400/60 bg-emerald-400/10 text-emerald-400' : 'vehicle-select-pending border-red-500/60 bg-red-500/10 text-red-300'"
                                    @change="handleVehicleYearChange"
                                >
                                    <option :value="null">{{ t('fields.select_year') }}</option>
                                    <option :value="missingYearOption" class="missing-vehicle-option">
                                        {{ t('vehicle.year_not_found') }}
                                    </option>
                                    <option
                                        v-for="year in availableYears"
                                        :key="year"
                                        :value="year"
                                    >
                                        {{ year }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div ref="modelSelectionSection" v-if="selectedBrand && selectedYear !== null" class="mobile-model-section grid gap-4 md:grid-cols-[minmax(0,1fr)_220px] md:items-end">
                            <div class="grid gap-3">
                                <label class="text-center text-sm font-medium text-neutral-300 md:text-left">{{ t('fields.model') }}</label>
                                <div class="mobile-model-buttons flex flex-wrap gap-2">
                                    <button
                                        v-for="model in models"
                                        :key="model ?? 'unknown-model'"
                                        type="button"
                                        @click="selectVehicleModel(model)"
                                        class="rounded-lg border px-4 py-3 text-sm transition"
                                        :class="
                                            sameVehicleModel(selectedModel, model, selectedBrand)
                                                ? 'border-amber-400 bg-amber-400 text-black'
                                                : 'border-amber-400 bg-[#121212] text-amber-400 active:bg-amber-400 active:text-black md:hover:bg-amber-400 md:hover:text-black'
                                        "
                                    >
                                        {{ displayVehicleModel(model) }}
                                    </button>
                                    <button
                                        type="button"
                                        class="mobile-missing-model-button rounded-lg border border-amber-400 bg-[#121212] px-4 py-3 text-sm text-amber-400 transition hover:bg-amber-400 hover:text-black"
                                        @click="openMissingModelForm"
                                    >
                                        {{ t('vehicle.model_not_found') }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        </div>
                        <div
                            v-if="isUniversalMode || selectedModel || customScreenProducts.length"
                            class="border-t border-neutral-800 pt-6"
                        >
                            <button ref="screenStepButton" type="button" :class="mainStepButtonClass('screen')" @click="toggleScreenStep">
                                <span class="step-context-label">{{ stepContextLabel('screen') }}</span>
                                <span v-if="selectedScreenVariantTitles.length === 0" class="block max-w-full truncate whitespace-nowrap">{{ t('steps.screen') }}</span>
                                <span
                                    v-for="variantTitle in selectedScreenVariantTitles"
                                    v-else
                                    :key="variantTitle"
                                    class="block max-w-full truncate whitespace-nowrap normal-case"
                                >
                                    {{ variantTitle }}
                                </span>
                                <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 stroke-current transition-transform" :class="openSteps.includes('screen') ? '' : 'rotate-180'" aria-hidden="true">
                                    <path d="m5 15 7-7 7 7" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                            <div v-if="openSteps.includes('screen')" id="screen-step-content" class="mt-6 min-w-0 max-w-full">
                            <div v-if="customScreenProducts.length" id="custom-screen-products" class="mb-6 grid gap-4 sm:grid-cols-2">
                                <article v-for="product in customScreenProducts" :key="`custom-screen-${product.key}`" class="grid gap-4 rounded-xl border-2 border-amber-400 bg-amber-400/10 p-4 sm:grid-cols-[7rem_minmax(0,1fr)]">
                                    <img v-if="product.image" :src="product.image" :alt="product.title" loading="lazy" decoding="async" class="h-28 w-full rounded-lg bg-[#121212] object-contain" />
                                    <div class="min-w-0" :class="product.image ? '' : 'sm:col-span-2'">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-400">{{ customQuoteCopy.section }}</p>
                                        <h3 class="product-title-three-lines mt-1 font-semibold text-white">{{ product.title }}</h3>
                                        <p v-if="product.variantTitle" class="truncate text-sm text-neutral-400">{{ displayVariantTitle(product.variantTitle) }}</p>
                                        <p class="mt-2 font-bold text-amber-400">{{ euroFormatter.format(product.price * cartQuantity(`custom:${product.key}`)) }}</p>

                                        <div v-if="!singleQuantity(`custom:${product.key}`)" class="mt-3 flex flex-wrap items-center gap-2">
                                            <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) - 1)">−</button>
                                            <b class="w-7 text-center">{{ cartQuantity(`custom:${product.key}`) }}</b>
                                            <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) + 1)">+</button>
                                            <button type="button" class="ml-auto rounded-lg border border-red-500 px-3 py-2 text-sm text-red-300" @click="toggleCustomProduct(product.key)">{{ customQuoteCopy.remove }}</button>
                                        </div>
                                    </div>
                                </article>
                            </div>
                            <div v-if="isUniversalMode" class="mb-6 rounded-xl border border-neutral-700 bg-[#121212] p-5">
                                <p class="text-center text-lg font-semibold text-white">{{ t('mode.din_question') }}</p>
                                <div class="mx-auto mt-4 grid max-w-lg grid-cols-2 gap-3">
                                    <button
                                        v-for="din in universalDinOptions"
                                        :key="din"
                                        type="button"
                                        class="rounded-xl border-2 px-4 py-5 text-lg font-bold transition"
                                        :class="selectedUniversalDin === din
                                            ? 'border-amber-400 bg-amber-400 text-black ring-2 ring-amber-400/30'
                                            : 'border-neutral-600 bg-neutral-900 text-white hover:border-amber-400 hover:text-amber-400'"
                                        @click="selectUniversalDin(din)"
                                    >
                                        {{ din === '1DIN' ? t('mode.one_din') : t('mode.two_din') }}
                                    </button>
                                </div>
                            </div>
                            <p
                                v-if="displayedScreenOptionCount > 0"
                                id="screen-availability-message"
                                class="mb-4 rounded-xl border border-emerald-400/40 bg-emerald-400/10 px-4 py-3 text-center text-sm font-semibold text-emerald-400"
                            >
                                {{ isUniversalMode
                                    ? (displayedScreenOptionCount === 1 ? t('screen.universal_available_option') : t('screen.universal_available_options', { count: displayedScreenOptionCount }))
                                    : (displayedScreenOptionCount === 1
                                        ? t('screen.available_option', { vehicle: `${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}` })
                                        : t('screen.available_options', { count: displayedScreenOptionCount, vehicle: `${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}` })) }}
                            </p>
                            <p v-if="specificScreensLoading || universalScreensLoading" class="rounded-xl border border-neutral-700 bg-[#121212] p-5 text-center text-neutral-400">…</p>
                            <div v-else-if="hasNoSpecificScreenForBudget" id="screen-alternative-message" class="rounded-xl border border-neutral-700 bg-[#121212] p-5">
                                <p class="text-sm leading-6 text-neutral-200">{{ t('budget.no_specific_screen') }}</p>
                                <div v-if="lowestSpecificVariantPrice !== null" class="mt-3 flex flex-wrap items-center gap-3">
                                    <p class="text-sm font-semibold text-amber-400">
                                        {{ t('budget.lowest_specific_price', { amount: lowestSpecificVariantPrice.toFixed(2) }) }}
                                    </p>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-amber-400 px-3 py-2 text-xs font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black"
                                        @click="useLowestSpecificVariantBudget"
                                    >
                                        {{ t('budget.show_lowest_variant') }}
                                    </button>
                                </div>
                                <div class="mt-4 flex flex-wrap gap-3">
                                    <button type="button" class="rounded-lg bg-amber-400 px-5 py-2.5 text-sm font-semibold text-black transition hover:bg-amber-300" @click="setConfiguratorMode('universal')">
                                        {{ t('budget.show_universal_yes') }}
                                    </button>
                                    <button type="button" class="rounded-lg border border-neutral-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-neutral-800" @click="toggleStep('screen')">
                                        {{ t('budget.show_universal_no') }}
                                    </button>
                                </div>
                            </div>
                            <p v-else-if="isUniversalMode && selectedUniversalDin !== null && displayedScreenVehicles.length === 0" id="screen-alternative-message" class="rounded-xl border border-neutral-700 bg-[#121212] p-5 text-sm text-neutral-300">
                                {{ t('budget.no_universal_screen') }}
                            </p>
                            <div v-else-if="(isUniversalMode || selectedYear !== null) && displayedScreenVehicles.length" class="mt-4 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-5">
                                <p v-if="isUniversalMode" class="rounded-lg border border-amber-400/30 bg-amber-400/5 p-3 text-sm leading-6 text-amber-200">{{ t('mode.universal_notice') }}</p>
                                <article
                                    v-for="vehicle in displayedScreenVehicles"
                                    :key="vehicle.id"
                                    :id="`screen-product-${vehicle.id}`"
                                    class="grid min-w-0 max-w-full grid-cols-[minmax(0,1fr)] gap-5 overflow-hidden rounded-xl border-2 p-4 transition lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]"
                                    :class="
                                        selectedVehicle?.id === vehicle.id
                                            ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400'
                                            : 'border-neutral-700 bg-[#121212]'
                                    "
                                >
                                    <ProductSheetLink v-if="isAdmin" :product-id="vehicle.id" class="lg:col-span-2" />
                                    <div v-if="requiresDashboardChoice(vehicle) && !selectedDashboardVariant(vehicle)" class="lg:col-span-2">
                                        <h3 class="mb-3 break-words text-center text-xl font-semibold text-white">{{ vehicle.title }}</h3>
                                        <h3 class="mb-5 text-center text-xl font-semibold text-white">{{ t('screen.original_radio_question') }}</h3>
                                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                            <button
                                                v-for="choice in dashboardChoices(vehicle)"
                                                :key="choice.variant"
                                                type="button"
                                                class="group rounded-xl border border-neutral-700 bg-neutral-950 p-3 text-center transition hover:border-amber-400 hover:bg-amber-400/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
                                                @click="selectDashboardVariant(vehicle, choice.variant)"
                                            >
                                                <img v-if="choice.image" :src="choice.image.url" :alt="dashboardVariantLabel(choice.variant)" class="h-64 w-full rounded-lg object-contain" loading="lazy" decoding="async" />
                                                <span class="mt-3 block font-semibold text-amber-400">{{ dashboardVariantLabel(choice.variant) }}</span>
                                            </button>
                                        </div>
                                    </div>
                                    <template v-else>
                                    <button
                                        type="button"
                                        class="mx-auto flex min-h-11 w-fit items-center gap-2 rounded-lg border border-amber-400 bg-[#121212] px-4 py-2.5 text-sm font-bold text-amber-400 transition hover:bg-amber-400/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white active:scale-[0.98] lg:col-span-2"
                                        :aria-label="productDetailsAriaLabel(vehicle.title)"
                                        @click="openProductDetails({ productId: vehicle.id, category: 'screen', key: vehicle.handle })"
                                    >
                                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                                        {{ t('screen.product_details') }}
                                    </button>
                                    <div class="relative flex min-h-64 items-center justify-center overflow-hidden rounded-xl border border-neutral-800 bg-[#121212] p-4">
                                        <button
                                            v-if="screenImage(vehicle)"
                                            type="button"
                                            class="flex h-full w-full items-center justify-center rounded-lg transition hover:bg-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 active:scale-[0.99]"
                                            :aria-label="productDetailsAriaLabel(vehicle.title)"
                                            @click="openProductDetails({ productId: vehicle.id, category: 'screen', key: vehicle.handle })"
                                        >
                                            <img
                                                :src="screenImage(vehicle)!"
                                                :alt="vehicle.title"
                                                loading="lazy"
                                                decoding="async"
                                                class="max-h-72 w-full rounded-lg object-contain object-center"
                                            />
                                        </button>
                                        <p v-else class="text-sm text-neutral-500">
                                            {{ t('vehicle.image_unavailable') }}
                                        </p>
                                        <div v-if="dashboardReferenceImages(vehicle).length" class="absolute bottom-3 left-3 right-3 flex min-w-0 flex-col items-start gap-2">
                                            <div class="flex max-w-full gap-2 overflow-x-auto">
                                                <button
                                                    v-for="image in dashboardReferenceImages(vehicle)"
                                                    :key="image.url"
                                                    type="button"
                                                    class="h-16 w-16 shrink-0 cursor-zoom-in overflow-hidden rounded-lg border-2 border-amber-400 bg-black shadow-lg sm:h-20 sm:w-20"
                                                    :aria-label="dashboardReferenceLabel(vehicle)"
                                                    @click.stop="openImageZoom(image.url, dashboardReferenceLabel(vehicle))"
                                                >
                                                    <img :src="image.url" :alt="dashboardReferenceLabel(vehicle)" class="h-full w-full object-cover" loading="lazy" decoding="async" />
                                                </button>
                                            </div>
                                            <div class="flex w-full min-w-0 items-center gap-2">
                                                <span class="min-w-0 flex-1 truncate rounded bg-black/80 px-2 py-1 text-left text-[11px] font-semibold text-white backdrop-blur" :title="dashboardReferenceLabel(vehicle)">{{ dashboardReferenceLabel(vehicle) }}</span>
                                                <button
                                                    v-if="requiresDashboardChoice(vehicle) && selectedDashboardVariant(vehicle)"
                                                    type="button"
                                                    class="shrink-0 whitespace-nowrap rounded border border-amber-400 bg-black/85 px-2 py-1 text-[11px] font-semibold text-amber-400 shadow transition hover:bg-amber-400 hover:text-black"
                                                    @click.stop="changeDashboardVariant(vehicle)"
                                                >
                                                    {{ changeDashboardVariantLabel() }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="product-title-three-lines mb-3 text-base font-semibold text-white">
                                            {{ vehicle.title }}
                                        </h3>
                                        <div
                                            v-if="singleScreenChoice(vehicle)"
                                            class="rounded-xl border p-4"
                                            :class="isScreenChoiceSelected(singleScreenChoice(vehicle)!) ? 'border-emerald-400 bg-emerald-400/10' : 'border-neutral-700 bg-[#121212]'"
                                        >
                                            <div class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="truncate font-semibold text-white">{{ displayVariantTitle(singleScreenChoice(vehicle)!.title) }}</p>
                                                    <p class="mt-1 text-lg font-bold text-amber-400"><PromotionPrice :price="singleScreenChoice(vehicle)!.price" :percentage="promotionForProduct(vehicle.id, singleScreenChoice(vehicle)!.id)?.discountPercent" :christmas-discount-cents="promotionForProduct(vehicle.id, singleScreenChoice(vehicle)!.id)?.christmasDiscountCents" :locale="props.locale" /></p>
                                                </div>
                                                <div v-if="(isScreenChoiceSelected(singleScreenChoice(vehicle)!)) && !singleQuantity(`screen:${singleScreenChoice(vehicle)!.id}`)" class="flex shrink-0 items-center gap-1.5">
                                                    <input type="number" min="1" inputmode="numeric" class="h-11 w-14 rounded-lg border border-neutral-600 bg-black px-1 text-center text-lg font-bold text-white outline-none focus:border-emerald-400" :value="cartQuantity(`screen:${singleScreenChoice(vehicle)!.id}`)" @change="setCartQuantityFromInput(`screen:${singleScreenChoice(vehicle)!.id}`, $event)" />
                                                    <span class="grid gap-1"><button type="button" class="flex h-5 w-8 items-center justify-center rounded border border-neutral-600 text-xs" @click="setCartQuantity(`screen:${singleScreenChoice(vehicle)!.id}`, cartQuantity(`screen:${singleScreenChoice(vehicle)!.id}`) + 1)">▲</button><button type="button" class="flex h-5 w-8 items-center justify-center rounded border border-neutral-600 text-xs" @click="setCartQuantity(`screen:${singleScreenChoice(vehicle)!.id}`, cartQuantity(`screen:${singleScreenChoice(vehicle)!.id}`) - 1)">▼</button></span>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                class="mt-4 w-full rounded-lg px-4 py-3 font-bold transition"
                                                :class="isScreenChoiceSelected(singleScreenChoice(vehicle)!) ? 'border border-red-500 bg-red-500/10 text-red-300 hover:bg-red-500 hover:text-white' : 'bg-amber-400 text-black hover:bg-amber-300'"
                                                @click="toggleScreenChoiceInCart(singleScreenChoice(vehicle)!)"
                                            >
                                                {{ isScreenChoiceSelected(singleScreenChoice(vehicle)!) ? funnelCopy.remove : funnelCopy.add }}
                                            </button>
                                        </div>
                                        <div v-else-if="selectedScreensForVehicle(vehicle).length" class="rounded-xl border border-emerald-400/50 bg-emerald-400/10 p-4 lg:hidden">
                                            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-400">{{ funnelCopy.selected }}</p>
                                            <div v-for="choice in selectedScreensForVehicle(vehicle)" :key="choice.id" class="mt-2 flex items-center justify-between gap-3">
                                                <span class="min-w-0 truncate font-semibold text-white">{{ displayVariantTitle(choice.title) }}</span>
                                                <span class="shrink-0 font-bold text-emerald-300"><PromotionPrice :price="choice.price" :percentage="promotionForProduct(vehicle.id, choice.id)?.discountPercent" :christmas-discount-cents="promotionForProduct(vehicle.id, choice.id)?.christmasDiscountCents" :locale="props.locale" /> × {{ cartQuantity(`screen:${choice.id}`) }}</span>
                                            </div>
                                            <button type="button" class="mt-4 w-full rounded-lg border border-emerald-400 px-4 py-2.5 font-semibold text-emerald-300 transition hover:bg-emerald-400 hover:text-black" @click="openVariantPicker(vehicle)">
                                                {{ funnelCopy.change }}
                                            </button>
                                        </div>
                                        <button v-else type="button" class="w-full rounded-xl bg-amber-400 px-5 py-4 text-base font-bold text-black transition hover:bg-amber-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white active:scale-[0.98] lg:hidden" @click="openVariantPicker(vehicle)">
                                            {{ funnelCopy.choose }}
                                        </button>
                                        <div v-if="!singleScreenChoice(vehicle)" class="hidden space-y-2 lg:block">
                                            <div
                                                v-for="choice in screenChoicesForVehicle(vehicle)"
                                                :key="`desktop-screen-choice-${choice.id}`"
                                                class="flex min-h-12 items-center gap-3 rounded-lg border px-3 py-2 transition"
                                                :class="isScreenChoiceSelected(choice) ? 'border-emerald-400 bg-emerald-400/10' : 'border-neutral-700 bg-[#121212]'"
                                            >
                                                <button type="button" class="flex min-w-0 flex-1 items-center justify-between gap-3 text-left" @click="toggleScreenChoiceInCart(choice)">
                                                    <span class="min-w-0 truncate text-sm font-semibold text-white">{{ displayVariantTitle(choice.title) }}</span>
                                                    <span class="shrink-0 whitespace-nowrap text-sm font-bold" :class="isScreenChoiceSelected(choice) ? 'text-emerald-300' : 'text-amber-400'"><PromotionPrice :price="choice.price" :percentage="promotionForProduct(vehicle.id, choice.id)?.discountPercent" :christmas-discount-cents="promotionForProduct(vehicle.id, choice.id)?.christmasDiscountCents" :locale="props.locale" /></span>
                                                </button>
                                                <div v-if="(isScreenChoiceSelected(choice)) && !singleQuantity(`screen:${choice.id}`)" class="flex shrink-0 items-center gap-1">
                                                    <button type="button" class="h-7 w-7 rounded border border-neutral-600 bg-black text-sm" @click="setCartQuantity(`screen:${choice.id}`, cartQuantity(`screen:${choice.id}`) - 1)">−</button>
                                                    <input type="number" min="1" inputmode="numeric" class="h-7 w-10 rounded border border-neutral-600 bg-black px-1 text-center text-sm font-bold text-white outline-none focus:border-emerald-400" :value="cartQuantity(`screen:${choice.id}`)" @change="setCartQuantityFromInput(`screen:${choice.id}`, $event)" />
                                                    <button type="button" class="h-7 w-7 rounded border border-neutral-600 bg-black text-sm" @click="setCartQuantity(`screen:${choice.id}`, cartQuantity(`screen:${choice.id}`) + 1)">+</button>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="shrink-0 rounded-md px-3 py-2 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white active:scale-[0.98]"
                                                    :class="isScreenChoiceSelected(choice) ? 'border border-red-500 bg-red-500/10 text-red-300 hover:bg-red-500 hover:text-white' : 'bg-amber-400 text-black hover:bg-amber-300'"
                                                    @click="toggleScreenChoiceInCart(choice)"
                                                >
                                                    {{ isScreenChoiceSelected(choice) ? funnelCopy.remove : funnelCopy.add }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    </template>
                                </article>
                            </div>
                            <div
                                v-else-if="isSpecificMode && selectedBrand && selectedModel && selectedYear"
                                id="screen-alternative-message"
                                class="mt-4 flex flex-col items-center gap-3 rounded-xl border border-red-500/60 bg-red-500/10 px-4 py-4 text-center text-sm"
                            >
                                <p class="font-semibold text-red-300">{{ t('screen.missing_message') }}</p>
                                <button
                                    type="button"
                                    class="rounded-lg bg-amber-400 px-5 py-3 font-semibold text-black transition hover:bg-amber-300"
                                    @click="openMissingScreenForm"
                                >{{ t('screen.missing_action') }}</button>
                            </div>
                            <p v-else-if="isSpecificMode" id="screen-alternative-message" class="mt-4 text-sm text-neutral-500">
                                {{ t('screen.select_vehicle') }}
                            </p>
                            </div>
                        </div>

                        <div
                            v-if="isUniversalMode || isSpecificMode || customCameraProducts.length"
                            class="border-t border-neutral-800 pt-6"
                        >
                            <button type="button" :class="mainStepButtonClass('camera')" @click="toggleStepAndCenter('camera', 'camera-step-content', false, 'start')">
                                <span class="step-context-label">{{ stepContextLabel('camera') }}</span>
                                <span v-if="cameraStepTitles.length === 0" class="block max-w-full truncate whitespace-nowrap uppercase">{{ t('steps.camera') }}</span>
                                <span
                                    v-for="(cameraTitle, index) in cameraStepTitles"
                                    v-else
                                    :key="`${index}-${cameraTitle}`"
                                    class="block max-w-full truncate whitespace-nowrap normal-case sm:max-w-lg"
                                >
                                    {{ cameraTitle }}
                                </span>
                                <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 stroke-current transition-transform" :class="openSteps.includes('camera') ? '' : 'rotate-180'" aria-hidden="true">
                                    <path d="m5 15 7-7 7 7" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                            <div v-if="openSteps.includes('camera')" id="camera-step-content" class="mt-6 min-w-0 max-w-full">
                            <div v-if="customCameraProducts.length" class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <article v-for="product in customCameraProducts" :key="`custom-camera-${product.key}`" class="overflow-hidden rounded-xl border-2 border-amber-400 bg-amber-400/10 p-4">
                                    <img v-if="product.image" :src="product.image" :alt="product.title" loading="lazy" decoding="async" class="h-36 w-full rounded-lg bg-[#121212] object-contain" />
                                    <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-amber-400">{{ customQuoteCopy.section }}</p>
                                    <h3 class="product-title-three-lines mt-1 font-semibold text-white">{{ product.title }}</h3>
                                    <p v-if="product.variantTitle" class="truncate text-sm text-neutral-400">{{ displayVariantTitle(product.variantTitle) }}</p>
                                    <p class="mt-2 font-bold text-amber-400">{{ euroFormatter.format(product.price * cartQuantity(`custom:${product.key}`)) }}</p>

                                    <div v-if="!singleQuantity(`custom:${product.key}`)" class="mt-3 flex items-center gap-2">
                                        <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) - 1)">−</button>
                                        <b class="w-7 text-center">{{ cartQuantity(`custom:${product.key}`) }}</b>
                                        <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) + 1)">+</button>
                                        <button type="button" class="ml-auto rounded-lg border border-red-500 px-3 py-2 text-sm text-red-300" @click="toggleCustomProduct(product.key)">{{ customQuoteCopy.remove }}</button>
                                    </div>
                                </article>
                            </div>
                            <p v-if="(isUniversalMode || isSpecificMode) && camerasLoading" class="py-8 text-center text-neutral-400">…</p>
                            <div v-else-if="isUniversalMode || isSpecificMode" id="camera-step-options" class="mt-4 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-3">
                                <ConfiguratorProductCard
                                    v-for="camera in visibleCameraOptions.filter((camera) => !camera.isDashcam)"
                                    :key="camera.key"
                                    :id="`product-camera-${camera.key}`"
                                    :title="camera.productTitle ?? camera.title"
                                    :image="camera.image"
                                    :details-label="t('screen.product_details')"
                                    :details-aria-label="productDetailsAriaLabel(camera.productTitle ?? camera.title)"
                                    :image-unavailable-label="t('vehicle.image_unavailable')"
                                    :promotion-price="camera.price * cartQuantity(`camera:${camera.key}`)"
                                    :promotion-percent="promotionForProduct(camera.productId, camera.variantId)?.discountPercent"
                                    :price-label="`${(camera.price * cartQuantity(`camera:${camera.key}`)).toFixed(2)} €`"
                                    :primary-label="camera.variants && camera.variants.length > 1
                                        ? (selectedCameraKeys.includes(camera.key) ? funnelCopy.change : funnelCopy.choose)
                                        : (selectedCameraKeys.includes(camera.key) ? funnelCopy.remove : funnelCopy.add)"
                                    :selected="selectedCameraKeys.includes(camera.key)"
                                    @details="openProductDetails({ productId: camera.productId!, category: 'camera', key: camera.key })"
                                    @primary="camera.variants && camera.variants.length > 1 ? openCameraVariantPicker(camera) : toggleCamera(camera.key)"
                                >
                                    <template v-if="!camera.isStandard" #tag>
                                        <span class="rounded bg-amber-400 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-black">
                                            {{ t('camera.specific_for_vehicle') }}
                                        </span>
                                    </template>
                                    <template v-if="camera.variantTitle" #subtitle>
                                        <p class="mt-1 text-sm text-neutral-400">{{ camera.variantTitle }}</p>
                                    </template>
                                    <template v-if="selectedCameraKeys.includes(camera.key)" #quantity>
                                        <div v-if="!singleQuantity(`camera:${camera.key}`)" class="flex items-center justify-end gap-1.5"><input type="number" min="1" max="4" inputmode="numeric" class="h-10 w-14 rounded-lg border border-neutral-600 bg-black text-center font-bold text-white" :value="cartQuantity(`camera:${camera.key}`)" @change="setCartQuantityFromInput(`camera:${camera.key}`, $event)" /><span class="grid gap-1"><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`camera:${camera.key}`, cartQuantity(`camera:${camera.key}`) + 1)">▲</button><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`camera:${camera.key}`, cartQuantity(`camera:${camera.key}`) - 1)">▼</button></span></div>
                                    </template>
                                </ConfiguratorProductCard>
                            </div>
                            <p
                                v-if="isSpecificMode && selectedBrand && selectedModel && selectedYear && !hasSpecificCameraOption"
                                class="mt-4 flex w-full flex-col items-center gap-1 text-center text-sm text-neutral-300"
                            >
                                <span>{{ t('camera.missing_question') }}</span>
                                <button
                                    type="button"
                                    class="font-semibold text-amber-400 underline underline-offset-2 hover:text-amber-300"
                                    @click="openMissingVehicleForm"
                                >{{ t('camera.missing_action') }}</button>
                            </p>
                            </div>
                        </div>

                        <div v-if="isUniversalMode || isSpecificMode" class="border-t border-neutral-800 pt-6">
                            <button type="button" :class="mainStepButtonClass('dashcam')" @click="toggleStepAndCenter('dashcam', 'dashcam-step-content', false, 'start')">
                                <span class="step-context-label">Dashcam</span>
                                <span v-if="!selectedCameras.some((camera) => camera.isDashcam)" class="block uppercase">+ Dashcam</span>
                                <span v-for="camera in selectedCameras.filter((camera) => camera.isDashcam)" :key="camera.key" class="block max-w-full truncate">{{ truncateStepTitle(camera.title) }}</span>
                            </button>
                            <div v-if="openSteps.includes('dashcam')" id="dashcam-step-content" class="mt-6 grid min-w-0 grid-cols-1 gap-4 md:grid-cols-3">
                                <p v-if="camerasLoading" class="text-sm text-neutral-400">…</p>
                                <p v-else-if="!visibleCameraOptions.some((camera) => camera.isDashcam)" class="text-sm text-neutral-400">{{ t('dashcam.no_options') }}</p>
                                <ConfiguratorProductCard
                                    v-for="camera in visibleCameraOptions.filter((camera) => camera.isDashcam)"
                                    :key="camera.key"
                                    :title="camera.productTitle ?? camera.title"
                                    :image="camera.image"
                                    :details-label="t('screen.product_details')"
                                    :details-aria-label="productDetailsAriaLabel(camera.productTitle ?? camera.title)"
                                    :image-unavailable-label="t('vehicle.image_unavailable')"
                                    :promotion-price="camera.price * cartQuantity(`camera:${camera.key}`)"
                                    :promotion-percent="promotionForProduct(camera.productId, camera.variantId)?.discountPercent"
                                    :price-label="`${(camera.price * cartQuantity(`camera:${camera.key}`)).toFixed(2)} €`"
                                    :primary-label="camera.variants && camera.variants.length > 1 ? (selectedCameraKeys.includes(camera.key) ? funnelCopy.change : funnelCopy.choose) : (selectedCameraKeys.includes(camera.key) ? funnelCopy.remove : funnelCopy.add)"
                                    :selected="selectedCameraKeys.includes(camera.key)"
                                    @details="openProductDetails({ productId: camera.productId!, category: 'camera', key: camera.key })"
                                    @primary="camera.variants && camera.variants.length > 1 ? openCameraVariantPicker(camera) : toggleCamera(camera.key)"
                                />
                            </div>
                        </div>

                        <div
                            v-if="isUniversalMode || isSpecificMode || customSpeakerProducts.length"
                            class="border-t border-neutral-800 pt-6"
                        >
                            <button type="button" :class="mainStepButtonClass('speaker')" @click="toggleStepAndCenter('speaker', 'speaker-step-content')">
                                <span class="step-context-label">{{ stepContextLabel('speaker') }}</span>
                                <span v-if="speakerStepTitles.length === 0" class="block max-w-full truncate whitespace-nowrap uppercase">{{ t('steps.speaker') }}</span>
                                <span
                                    v-for="(speakerTitle, index) in speakerStepTitles"
                                    v-else
                                    :key="`${index}-${speakerTitle}`"
                                    class="block max-w-full truncate whitespace-nowrap normal-case sm:max-w-lg"
                                >
                                    {{ speakerTitle }}
                                </span>
                                <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 stroke-current transition-transform" :class="openSteps.includes('speaker') ? '' : 'rotate-180'" aria-hidden="true">
                                    <path d="m5 15 7-7 7 7" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                            <div v-if="openSteps.includes('speaker')" id="speaker-step-content" class="mt-6 min-w-0 max-w-full">
                            <div v-if="customSpeakerProducts.length" class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <article v-for="product in customSpeakerProducts" :key="`custom-speaker-${product.key}`" class="overflow-hidden rounded-xl border-2 border-amber-400 bg-amber-400/10 p-4">
                                    <img v-if="product.image" :src="product.image" :alt="product.title" loading="lazy" decoding="async" class="h-36 w-full rounded-lg bg-[#121212] object-contain" />
                                    <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-amber-400">{{ customQuoteCopy.section }}</p>
                                    <h3 class="product-title-three-lines mt-1 font-semibold text-white">{{ product.title }}</h3>
                                    <p v-if="product.variantTitle" class="truncate text-sm text-neutral-400">{{ displayVariantTitle(product.variantTitle) }}</p>
                                    <p class="mt-2 font-bold text-amber-400">{{ euroFormatter.format(product.price * cartQuantity(`custom:${product.key}`)) }}</p>

                                    <div v-if="!singleQuantity(`custom:${product.key}`)" class="mt-3 flex items-center gap-2">
                                        <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) - 1)">−</button>
                                        <b class="w-7 text-center">{{ cartQuantity(`custom:${product.key}`) }}</b>
                                        <button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) + 1)">+</button>
                                        <button type="button" class="ml-auto rounded-lg border border-red-500 px-3 py-2 text-sm text-red-300" @click="toggleCustomProduct(product.key)">{{ customQuoteCopy.remove }}</button>
                                    </div>
                                </article>
                            </div>
                            <p v-if="(isUniversalMode || isSpecificMode) && speakersLoading" class="py-8 text-center text-neutral-400">…</p>
                            <div v-else-if="isUniversalMode || isSpecificMode" id="speaker-step-controls" class="mobile-model-section mt-4 grid min-w-0 max-w-2xl grid-cols-[minmax(0,1fr)] gap-4">
                                <div>
                                    <div class="mobile-model-buttons flex flex-wrap gap-2">
                                        <button
                                            v-for="category in speakerCategories"
                                            :key="category"
                                            type="button"
                                            class="rounded-lg border px-4 py-3 text-sm transition"
                                            :class="
                                                selectedSpeakerCategory === category
                                                    ? 'border-amber-400 bg-amber-400 text-black'
                                                    : 'border-amber-400 bg-[#121212] text-amber-400 hover:bg-amber-400 hover:text-black'
                                            "
                                            @click="toggleSpeakerCategory(category)"
                                        >
                                            {{ formatSpeakerCategory(category) }}
                                        </button>
                                    </div>
                                </div>
                                <div v-if="selectedSpeakerCategory" id="speaker-size-step">
                                <p class="mb-2 block text-sm font-medium text-neutral-300">
                                    {{ t('speaker.size') }}
                                </p>
                                <div class="mobile-model-buttons flex flex-wrap gap-2">
                                    <button
                                        v-for="size in speakerSizes"
                                        :key="size"
                                        type="button"
                                        class="rounded-lg border px-4 py-3 text-sm transition"
                                        :class="selectedSpeakerSizes === size ? 'border-amber-400 bg-amber-400 text-black' : 'border-amber-400 bg-[#121212] text-amber-400 hover:bg-amber-400 hover:text-black'"
                                        @click="toggleSpeakerSize(size)"
                                    >
                                        {{ formatSpeakerSize(size) }}
                                    </button>
                                </div>
                                </div>
                            </div>

                            <div v-if="visibleSpeakerOptions.length" id="speaker-options-step" class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <ConfiguratorProductCard
                                    v-for="speaker in visibleSpeakerOptions"
                                    :key="speaker.key"
                                    :id="`product-speaker-${speaker.key}`"
                                    :title="speaker.productTitle"
                                    :image="speaker.image"
                                    :details-label="t('screen.product_details')"
                                    :details-aria-label="productDetailsAriaLabel(speaker.productTitle)"
                                    :image-unavailable-label="t('vehicle.image_unavailable')"
                                    :promotion-price="speaker.price * cartQuantity(`speaker:${speaker.key}`)"
                                    :promotion-percent="promotionForProduct(speaker.productId, speaker.variantId)?.discountPercent"
                                    :price-label="`${(speaker.price * cartQuantity(`speaker:${speaker.key}`)).toFixed(2)} €`"
                                    :primary-label="selectedSpeakerKeys.includes(speaker.key) ? funnelCopy.remove : funnelCopy.add"
                                    :selected="selectedSpeakerKeys.includes(speaker.key)"
                                    @details="openProductDetails({ productId: speaker.productId!, category: 'speaker', key: speaker.key })"
                                    @primary="toggleSpeaker(speaker.key)"
                                >
                                    <template v-if="speaker.variantTitle" #subtitle>
                                        <p class="mt-1 text-sm text-neutral-400">{{ speaker.variantTitle }}</p>
                                    </template>
                                    <template v-if="selectedSpeakerKeys.includes(speaker.key)" #quantity>
                                        <div v-if="!singleQuantity(`speaker:${speaker.key}`)" class="flex items-center justify-end gap-1.5"><input type="number" min="1" max="4" inputmode="numeric" class="h-10 w-14 rounded-lg border border-neutral-600 bg-black text-center font-bold text-white" :value="cartQuantity(`speaker:${speaker.key}`)" @change="setCartQuantityFromInput(`speaker:${speaker.key}`, $event)" /><span class="grid gap-1"><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`speaker:${speaker.key}`, cartQuantity(`speaker:${speaker.key}`) + 1)">▲</button><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`speaker:${speaker.key}`, cartQuantity(`speaker:${speaker.key}`) - 1)">▼</button></span></div>
                                    </template>
                                </ConfiguratorProductCard>
                            </div>
                            <p v-else-if="selectedSpeakerCategory && selectedSpeakerSizes" id="speaker-options-step" class="mt-4 text-sm text-neutral-500">
                                {{ t('speaker.no_options') }}
                            </p>
                            </div>
                        </div>

                        <div
                            v-if="hasSelectedProducts"
                            class="border-t border-neutral-800 pt-6"
                        >
                            <button type="button" :class="mainStepButtonClass('installation')" @click="toggleStepAndCenter('installation', 'postal-code', true); installationRequested = true">
                                <span class="step-context-label">{{ stepContextLabel('installation') }}</span>
                                <span class="block max-w-full truncate whitespace-nowrap sm:max-w-lg" :class="selectedInstallation ? 'normal-case' : 'uppercase'">{{ installationStepTitle }}</span>
                                <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 stroke-current transition-transform" :class="openSteps.includes('installation') ? '' : 'rotate-180'" aria-hidden="true">
                                    <path d="m5 15 7-7 7 7" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                            <div v-if="openSteps.includes('installation')" id="installation-step-content" class="mt-6">
                            <p v-if="hasSelectedProducts" class="mt-2 max-w-3xl text-sm leading-6 text-neutral-400">
                                {{ t('installation.intro') }}
                            </p>
                            <p
                                v-if="hasSelectedProducts"
                                class="mt-3 max-w-3xl rounded-lg border border-amber-400/30 bg-amber-400/5 p-3 text-sm leading-6 text-amber-200"
                            >
                                {{ t('installation.payment_notice') }}
                            </p>
                            <div v-if="installationRequested" class="mt-4 rounded-xl border border-neutral-800 bg-[#121212] p-4">
                                <label for="postal-code" class="block text-sm font-medium text-neutral-200">
                                    {{ t('installation.question') }}
                                </label>
                                <div class="mt-3 flex flex-col gap-3 sm:flex-row">
                                    <input
                                        id="postal-code"
                                        v-model="postalCode"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="5"
                                        :placeholder="t('installation.postal_placeholder')"
                                        class="min-w-0 flex-1 rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white placeholder:text-neutral-600"
                                        @input="handlePostalCodeInput"
                                        @keyup.enter="checkPostalCode"
                                    />
                                    <button id="postal-code-check" type="button" class="rounded-lg bg-amber-400 px-5 py-3 text-sm font-semibold text-black transition hover:bg-amber-300" @click="checkPostalCode">
                                        {{ t('installation.check') }}
                                    </button>
                                </div>
                                <p v-if="postalCodeError" id="installation-availability-message" class="mt-3 text-sm text-red-400">{{ postalCodeError }}</p>
                                <div v-else-if="checkedPostalCode && matchedInstallationZone" id="installation-availability-message" class="mt-3 text-sm text-emerald-400">
                                    <p>{{ t('installation.available_zone', { zone: matchedInstallationZone.name }) }}</p>
                                    <div v-if="matchedInstallationZone.installerAddress || matchedInstallationZone.installerPhone" class="mt-2 grid gap-1 text-neutral-300">
                                        <p v-if="matchedInstallationZone.installerAddress">📍 {{ matchedInstallationZone.installerAddress }}</p>
                                        <a v-if="matchedInstallationZone.installerPhone" :href="`tel:${matchedInstallationZone.installerPhone}`" class="w-fit font-semibold text-amber-400 underline underline-offset-2">☎ {{ matchedInstallationZone.installerPhone }}</a>
                                    </div>
                                </div>
                                <div v-else-if="checkedPostalCode" id="installation-availability-message" class="mt-3 flex flex-col items-center gap-3 rounded-lg border border-red-500/60 bg-red-500/10 px-4 py-3 text-center text-sm text-red-300">
                                    <p>
                                        {{ t('installation.unavailable') }}
                                        <a
                                            :href="headerContactUrl"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="font-semibold underline underline-offset-2 hover:text-red-200"
                                        >{{ t('installation.contact_details_link') }}</a>
                                        {{ t('installation.contact_details_suffix') }}.
                                    </p>
                                    <a
                                        :href="headerContactUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg bg-amber-400 px-5 py-3 font-semibold text-black transition hover:bg-amber-300"
                                    >{{ t('installation.request_button') }}</a>
                                </div>
                                <p v-else class="mt-3 text-sm text-neutral-500">
                                    {{ t('installation.check_to_view') }}
                                </p>
                            </div>

                            <div class="mt-4 grid gap-5 lg:grid-cols-[1.05fr_.95fr]">
                            <div v-if="checkedPostalCode && hasThreeStepInstallationFlow && hasSelectedProducts" class="contents">
                                <div v-if="hasSelectedProducts" id="installation-zone-step" class="rounded-xl border border-neutral-800 bg-[#121212] p-4 sm:p-6">
                                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-amber-400">
                                        {{ t('installation.zone_step', { step: 1 }) }}
                                    </p>
                                    <h3 v-if="isGranCanaria" class="mt-2 text-xl font-semibold text-white">
                                        {{ t('installation.zone_question') }}
                                    </h3>
                                    <p v-if="isGranCanaria" class="mt-2 text-sm leading-6 text-neutral-400">
                                        {{ t('installation.zone_help') }}
                                    </p>

                                    <div v-if="isGranCanaria" class="relative mx-auto mt-5 max-w-sm overflow-hidden rounded-xl">
                                        <img
                                            src="/images/installation/gran-canaria-zones.png"
                                            :alt="t('installation.map_label')"
                                            loading="lazy"
                                            decoding="async"
                                            class="h-auto w-full"
                                        />
                                        <button
                                            type="button"
                                            :aria-label="t('installation.zone_north')"
                                            class="absolute inset-0 cursor-pointer transition hover:bg-amber-400/10"
                                            :class="selectedServiceZone === 'north' ? 'bg-amber-400/20' : ''"
                                            style="clip-path: polygon(6% 8%, 92% 8%, 64% 41%, 5% 43%);"
                                            @click="toggleServiceZone('north')"
                                        />
                                        <button
                                            type="button"
                                            :aria-label="t('installation.zone_capital')"
                                            class="absolute inset-0 cursor-pointer transition hover:bg-amber-400/10"
                                            :class="selectedServiceZone === 'capital' ? 'bg-amber-400/20' : ''"
                                            style="clip-path: polygon(64% 8%, 96% 15%, 96% 48%, 65% 43%, 45% 39%, 64% 28%);"
                                            @click="toggleServiceZone('capital')"
                                        />
                                        <button
                                            type="button"
                                            :aria-label="t('installation.zone_south')"
                                            class="absolute inset-0 cursor-pointer transition hover:bg-amber-400/10"
                                            :class="selectedServiceZone === 'south' ? 'bg-amber-400/20' : ''"
                                            style="clip-path: polygon(5% 41%, 45% 39%, 65% 43%, 96% 48%, 94% 91%, 9% 91%);"
                                            @click="toggleServiceZone('south')"
                                        />
                                    </div>

                                    <div v-if="isGranCanaria" class="mt-4 grid gap-2">
                                        <button
                                            v-for="zone in serviceZones"
                                            :key="zone.key"
                                            type="button"
                                            class="rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === zone.key ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone(zone.key)"
                                        >
                                            <span class="block">{{ zone.label }}</span>
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide" :class="selectedServiceZone === zone.key ? 'text-black/70' : 'text-amber-400'">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </div>

                                    <template v-else-if="isTenerife">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.tenerife_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.tenerife_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'tenerife' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('tenerife')"
                                        >
                                            <img src="/images/installation/tenerife-san-isidro-zone.png" :alt="t('installation.tenerife_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'tenerife' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('tenerife')"
                                        >
                                            {{ t('installation.tenerife_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isFuerteventura">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.fuerteventura_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.fuerteventura_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'fuerteventura' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('fuerteventura')"
                                        >
                                            <img src="/images/installation/fuerteventura-zone.png" :alt="t('installation.fuerteventura_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'fuerteventura' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('fuerteventura')"
                                        >
                                            {{ t('installation.fuerteventura_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isLanzarote">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.lanzarote_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.lanzarote_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'lanzarote' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('lanzarote')"
                                        >
                                            <img src="/images/installation/lanzarote-zone.png" :alt="t('installation.lanzarote_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'lanzarote' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('lanzarote')"
                                        >
                                            {{ t('installation.lanzarote_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isMadrid">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.madrid_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.madrid_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'madrid' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('madrid')"
                                        >
                                            <img src="/images/installation/madrid-humanes-zone.png" :alt="t('installation.madrid_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'madrid' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('madrid')"
                                        >
                                            {{ t('installation.madrid_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isBarcelona">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.barcelona_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.barcelona_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'barcelona' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('barcelona')"
                                        >
                                            <img src="/images/installation/barcelona-hospitalet-zone.png" :alt="t('installation.barcelona_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'barcelona' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('barcelona')"
                                        >
                                            {{ t('installation.barcelona_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isMalaga">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.malaga_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.malaga_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'malaga' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('malaga')"
                                        >
                                            <img src="/images/installation/malaga-moraima-zone.png" :alt="t('installation.malaga_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'malaga' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('malaga')"
                                        >
                                            {{ t('installation.malaga_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else-if="isMurcia">
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.murcia_zone_title') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">{{ t('installation.murcia_zone_help') }}</p>
                                        <button
                                            type="button"
                                            class="relative mx-auto mt-5 block max-w-sm overflow-hidden rounded-xl border transition"
                                            :class="selectedServiceZone === 'murcia' ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400' : 'border-neutral-700 hover:border-amber-400'"
                                            @click="toggleServiceZone('murcia')"
                                        >
                                            <img src="/images/installation/murcia-center-zone.png" :alt="t('installation.murcia_map_label')" class="h-auto w-full" loading="lazy" decoding="async" />
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-4 w-full rounded-lg border px-4 py-3 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'murcia' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('murcia')"
                                        >
                                            {{ t('installation.murcia_zone_option') }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </button>
                                    </template>
                                    <template v-else>
                                        <h3 class="mt-2 text-xl font-semibold text-white">{{ t('installation.zone_question') }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-neutral-400">
                                            {{ matchedInstallationZone?.name }}
                                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide">{{ t('installation.click_here') }}</span>
                                        </p>
                                        <button
                                            type="button"
                                            class="mt-5 w-full rounded-xl border px-4 py-4 text-left text-sm font-medium transition"
                                            :class="selectedServiceZone === 'configured' ? 'border-amber-400 bg-amber-400 text-black' : 'border-neutral-700 bg-neutral-900 text-neutral-200 hover:border-amber-400'"
                                            @click="toggleServiceZone('configured')"
                                        >
                                            {{ matchedInstallationZone?.name }}
                                        </button>
                                    </template>
                                </div>

                                <div v-if="requiresPrecheck" id="installation-precheck-step" class="rounded-xl border border-neutral-800 bg-[#121212] p-4 sm:p-6">
                                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-amber-400">
                                        {{ t('installation.precheck_step', { step: precheckStepNumber }) }}
                                    </p>
                                    <h3 class="mt-2 text-xl font-semibold text-white">
                                        {{ t('installation.precheck_question') }}
                                    </h3>
                                    <p class="mt-2 text-sm leading-6 text-neutral-400">
                                        {{ t('installation.precheck_help') }}
                                    </p>

                                    <div class="mt-5 grid gap-3">
                                        <button
                                            type="button"
                                            :disabled="!selectedServiceZone"
                                            class="rounded-xl border p-4 text-left transition disabled:cursor-not-allowed disabled:opacity-40"
                                            :class="selectedPrecheckMethod === 'self' ? 'border-amber-400 bg-amber-400/10' : 'border-neutral-700 bg-neutral-900 hover:border-amber-400'"
                                            @click="togglePrecheckMethod('self')"
                                        >
                                            <span class="block font-semibold text-white">{{ t('installation.precheck_self_title') }}</span>
                                            <span class="mt-1 block text-sm leading-5 text-neutral-400">{{ t('installation.precheck_self_description') }}</span>
                                            <span class="mt-3 block text-sm font-bold text-emerald-400">{{ t('installation.precheck_free_action') }}</span>
                                        </button>
                                        <div
                                            class="rounded-xl border p-4 text-left transition disabled:cursor-not-allowed disabled:opacity-40"
                                            :class="selectedPrecheckMethod === 'installer' ? 'border-amber-400 bg-amber-400/10' : 'border-neutral-700 bg-neutral-900 hover:border-amber-400'"
                                        >
                                            <span class="block font-semibold text-white">{{ t('installation.precheck_installer_title') }}</span>
                                            <span class="mt-1 block text-sm leading-5 text-neutral-400">{{ t('installation.precheck_installer_description') }}</span>
                                            <span class="mt-3 block whitespace-nowrap text-sm font-bold text-amber-400">{{ (precheckProduct?.price ?? 25).toFixed(2) }} €</span>
                                            <div v-if="selectedPrecheckMethod === 'installer'" class="mt-3 flex items-center justify-end gap-1.5"><input type="number" min="1" max="4" inputmode="numeric" class="h-10 w-14 rounded-lg border border-neutral-600 bg-black text-center font-bold text-white" :value="cartQuantity('precheck:installer')" @change="setCartQuantityFromInput('precheck:installer', $event)" /><span class="grid gap-1"><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity('precheck:installer', cartQuantity('precheck:installer') + 1)">▲</button><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity('precheck:installer', cartQuantity('precheck:installer') - 1)">▼</button></span></div>
                                            <button type="button" class="mt-3 w-full rounded-lg px-3 py-2.5 text-sm font-bold transition disabled:opacity-40" :disabled="!selectedServiceZone" :class="selectedPrecheckMethod === 'installer' ? 'border border-red-500 bg-red-500/10 text-red-300' : 'bg-amber-400 text-black'" @click="togglePrecheckMethod('installer')">{{ selectedPrecheckMethod === 'installer' ? funnelCopy.remove : funnelCopy.add }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                id="installation-final-step"
                                v-if="
                                    (!hasSelectedProducts && checkedPostalCode && matchedInstallationZone) ||
                                    (
                                        hasSelectedProducts &&
                                        checkedPostalCode &&
                                        matchedInstallationZone &&
                                        (!hasThreeStepInstallationFlow || selectedServiceZone) &&
                                        (selectedPrecheckMethod || !requiresPrecheck)
                                    )
                                "
                                class="rounded-xl border border-neutral-800 bg-[#121212] p-4 sm:p-6"
                                :class="requiresPrecheck ? 'lg:col-span-2' : ''"
                            >
                                <h3 class="text-sm font-semibold uppercase tracking-[0.24em] text-amber-400">{{ t(hasSelectedProducts ? 'installation.final_installation' : 'installation.standalone_installation', { step: finalInstallationStepNumber }) }}</h3>
                                <p class="mt-1 text-sm text-neutral-400">{{ t(hasSelectedProducts ? 'installation.final_installation_help' : 'installation.standalone_installation_help') }}</p>
                            <div
                                class="mt-4 grid gap-4"
                                :class="requiresPrecheck ? 'md:grid-cols-2 xl:grid-cols-4' : 'grid-cols-1'"
                            >
                                <article
                                    v-for="installation in visibleInstallationOptions"
                                    :key="installation.key"
                                    :id="`product-installation-${installation.key}`"
                                    class="relative overflow-hidden rounded-xl border transition"
                                    :class="
                                        selectedInstallationKey === installation.key
                                            ? 'border-amber-400 bg-amber-400/10 ring-1 ring-amber-400'
                                            : 'border-neutral-700 bg-neutral-900 hover:border-amber-400'
                                    "
                                >
                                    <div class="absolute left-4 top-4 flex items-center gap-2" aria-hidden="true">
                                        <span
                                            v-if="installationIcons(installation).speaker"
                                            class="grid size-10 place-items-center rounded-lg bg-amber-400 text-black shadow-sm shadow-black/30"
                                        >
                                            <svg viewBox="0 0 32 32" class="size-7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <circle cx="16" cy="16" r="10.5" stroke="currentColor" stroke-width="2" />
                                                <circle cx="16" cy="16" r="6.5" stroke="currentColor" stroke-width="2" />
                                                <circle cx="16" cy="16" r="2.2" fill="currentColor" />
                                                <path d="M10.4 8.1 21.6 23.9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" opacity=".7" />
                                            </svg>
                                        </span>
                                        <span
                                            v-if="installationIcons(installation).camera"
                                            class="grid size-10 place-items-center rounded-lg bg-amber-400 text-black shadow-sm shadow-black/30"
                                        >
                                            <svg viewBox="0 0 32 32" class="size-7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <rect x="6" y="7" width="20" height="18" rx="5" stroke="currentColor" stroke-width="2" />
                                                <circle cx="16" cy="16" r="4.5" stroke="currentColor" stroke-width="2" />
                                                <circle cx="23" cy="10.5" r="1.4" fill="currentColor" />
                                            </svg>
                                        </span>
                                        <span
                                            v-if="installationIcons(installation).screen"
                                            class="grid size-10 place-items-center rounded-lg bg-amber-400 text-black shadow-sm shadow-black/30"
                                        >
                                            <svg viewBox="0 0 32 32" class="size-7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <rect x="5" y="7" width="22" height="15" rx="2" stroke="currentColor" stroke-width="2" />
                                                <path d="M16 22v4M11.5 26h9" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                                            </svg>
                                        </span>
                                    </div>
                                    <div class="grid min-h-40 w-full content-end gap-2 p-4 pt-16 text-left">
                                        <p class="text-sm font-medium text-neutral-100">
                                            {{ installation.title }}
                                        </p>
                                        <p class="text-lg font-semibold text-white">
                                            {{ (installation.price * cartQuantity(`installation:${installation.key}`)).toFixed(2) }} €
                                        </p>
                                        <div v-if="selectedInstallationKey === installation.key" class="flex items-center justify-end gap-1.5"><input type="number" min="1" max="4" inputmode="numeric" class="h-10 w-14 rounded-lg border border-neutral-600 bg-black text-center font-bold text-white" :value="cartQuantity(`installation:${installation.key}`)" @change="setCartQuantityFromInput(`installation:${installation.key}`, $event)" /><span class="grid gap-1"><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`installation:${installation.key}`, cartQuantity(`installation:${installation.key}`) + 1)">▲</button><button type="button" class="h-[18px] w-7 rounded border border-neutral-600 text-[10px]" @click="setCartQuantity(`installation:${installation.key}`, cartQuantity(`installation:${installation.key}`) - 1)">▼</button></span></div>
                                        <button type="button" class="mt-1 w-full rounded-lg px-3 py-2.5 text-sm font-bold transition" :class="selectedInstallationKey === installation.key ? 'border border-red-500 bg-red-500/10 text-red-300' : 'bg-amber-400 text-black'" @click="selectedInstallationKey = selectedInstallationKey === installation.key ? null : installation.key">{{ selectedInstallationKey === installation.key ? funnelCopy.remove : funnelCopy.add }}</button>
                                    </div>
                                </article>
                            </div>
                                <p v-if="hasSelectedProducts && !visibleInstallationOptions.length" class="mt-4 text-sm text-amber-400">
                                    {{ t('installation.contact_for_combination') }}
                                </p>
                                <div v-if="hasSelectedProducts && !visibleInstallationOptions.length" class="mt-3 flex flex-wrap gap-3 text-sm">
                                    <a
                                        :href="`mailto:${footerContact.email}`"
                                        class="font-semibold text-amber-400 underline underline-offset-2 hover:text-amber-300"
                                    >{{ t('installation.contact_email') }}: {{ footerContact.email }}</a>
                                    <a
                                        :href="footerContact.whatsappUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="font-semibold text-amber-400 underline underline-offset-2 hover:text-amber-300"
                                    >{{ t('installation.contact_whatsapp') }}: {{ footerContact.phone }}</a>
                                </div>

                            </div>
                            </div>
                            </div>
                        </div>
                    </div>
                </section>

                <aside ref="quotePanel" class="hidden flex-col overflow-hidden rounded-2xl border border-neutral-800 bg-[#121212] p-4 lg:sticky lg:top-6 lg:flex lg:h-[calc(100vh-3rem)] lg:self-start">
                    <div class="shrink-0 overflow-hidden rounded-xl border border-neutral-800 bg-[#121212]">
                        <div
                            v-if="isSpecificMode && selectedBrand"
                            class="grid"
                        >
                            <div class="flex min-w-0 flex-col items-center gap-2 border-b border-neutral-800 bg-[#121212] p-4 sm:flex-row sm:gap-4">
                                <img
                                    v-if="selectedBrandImageUrl && failedBrandImage !== selectedBrandImageUrl"
                                    :src="selectedBrandImageUrl"
                                    :alt="selectedBrand"
                                    class="h-16 w-24 shrink-0 object-contain object-center sm:h-12 sm:w-16"
                                    @error="failedBrandImage = selectedBrandImageUrl"
                                />
                                <div class="hidden min-w-0 sm:block">
                                    <p class="truncate text-xs font-medium uppercase tracking-wider text-neutral-500">
                                        {{ selectedBrand }}
                                    </p>
                                    <div class="mt-1 flex min-w-0 items-baseline gap-2">
                                        <p v-if="selectedModel" class="min-w-0 truncate text-lg font-semibold text-white">
                                            {{ displayVehicleModel(selectedModel) }}
                                        </p>
                                        <p v-if="selectedYear" class="shrink-0 text-sm text-neutral-400">
                                            {{ selectedYear }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex min-w-0 max-w-full items-baseline justify-center gap-2 sm:hidden">
                                    <p class="shrink-0 truncate text-xs font-medium uppercase tracking-wider text-neutral-500">{{ selectedBrand }}</p>
                                    <p v-if="selectedModel" class="min-w-0 truncate text-lg font-semibold text-white">{{ displayVehicleModel(selectedModel) }}</p>
                                    <p v-if="selectedYear" class="shrink-0 text-sm text-neutral-400">{{ selectedYear }}</p>
                                </div>
                            </div>

                            <div class="flex h-44 min-w-0 items-center justify-center bg-[#121212] p-1 lg:h-24 xl:h-28">
                                <button
                                    v-if="selectedVehicleImageUrl && failedVehicleImage !== selectedVehicleImageUrl"
                                    type="button"
                                    class="flex h-full w-full cursor-zoom-in items-center justify-center"
                                    :aria-label="t('vehicle.zoom')"
                                    @click="openImageZoom(selectedVehicleImageUrl, `${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`)"
                                >
                                    <img
                                        :src="selectedVehicleImageUrl"
                                        :alt="`${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`"
                                        class="h-full w-full object-contain"
                                        @error="failedVehicleImage = selectedVehicleImageUrl"
                                    />
                                </button>
                                <img
                                    v-else
                                    :src="brandLogoUrl"
                                    alt=""
                                    :class="isItalianStore ? 'h-full max-h-32 w-44 max-w-full object-cover opacity-80' : 'h-full w-full object-contain p-6 opacity-80'"
                                />
                            </div>
                        </div>
                        <div v-else class="flex h-44 items-center justify-center bg-[#121212] p-1 lg:h-24 xl:h-28">
                            <img
                                :src="brandLogoUrl"
                                alt=""
                                :class="isItalianStore ? 'h-full max-h-32 w-44 max-w-full object-cover opacity-80' : 'h-full w-full object-contain p-6 opacity-80'"
                            />
                        </div>
                    </div>

                    <div ref="quoteSummaryScroll" class="quote-scrollbar quote-summary-scrollbar lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pr-2">
                    <div>
                    <p id="full-quote-summary" class="mt-6 text-sm font-semibold uppercase tracking-[0.24em] text-amber-400">
                        {{ t('quote.title') }}
                    </p>

                    <div
                        v-if="selectedScreens.length || selectedCameras.length || selectedSpeakers.length"
                        class="mt-4 rounded-xl border px-4 py-3 text-sm"
                        :class="
                            customDiscount || activeDiscount
                                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300'
                                : 'border-amber-400/40 bg-amber-400/10 text-amber-300'
                        "
                    >
                        <template v-if="customDiscount">
                            {{ discountLabel }}
                        </template>
                        <template v-else-if="!activeDiscount && nextDiscount">
                            {{ automaticDiscountRemainingMessage(nextDiscount) }}
                        </template>
                        <template v-else-if="activeDiscount">
                            {{ automaticDiscountAppliedMessage(activeDiscount) }}
                            <span v-if="nextDiscount" class="mt-1 block text-emerald-200/80">
                                {{ automaticDiscountRemainingMessage(nextDiscount) }}
                            </span>
                        </template>
                    </div>

                    <div class="mt-6 space-y-4">
                        <div class="space-y-3 rounded-xl border border-neutral-800 bg-neutral-900 p-4">
                            <div
                                v-for="screen in selectedScreens"
                                :key="screen.id"
                                class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-4 gap-y-2"
                            >
                                <button type="button" class="summary-remove-button" :aria-label="t('actions.remove_product')" @click="removeSelectedScreen(screen.id)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <button
                                        type="button"
                                        class="summary-product-link"
                                        @click="goToSelectedProduct('screen', screen.id)"
                                    >
                                        <span>{{ displayVariantTitle(screen.title) }}</span>
                                    </button>
                                    <p class="text-sm text-neutral-500">
                                        {{ t('screen.label') }}<span v-if="screen.color"> · {{ t('screen.color') }}: {{ screen.color }}</span>
                                    </p>
                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold">
                                    {{ screen.price.toFixed(2) }} €
                                </p>
                                <div v-if="isAdmin && !hasPromotions" class="col-span-3 min-w-0"><ProductDiscountEditor :items="discountProducts.filter(p => p.key === `variant:${screen.id}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                            </div>

                            <div
                                v-for="speaker in selectedSpeakers"
                                :key="speaker.key"
                                class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-4 gap-y-2"
                            >
                                <button type="button" class="summary-remove-button" :aria-label="t('actions.remove_product')" @click="toggleSpeaker(speaker.key)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <button
                                        type="button"
                                        class="summary-product-link"
                                        @click="goToSelectedProduct('speaker', speaker.key)"
                                    >
                                        <span>{{ speaker.productTitle }}</span>
                                    </button>
                                    <p class="text-sm text-neutral-500">{{ t('speaker.label') }}</p>
                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold">
                                    {{ speaker.price.toFixed(2) }} €
                                </p>
                                <div v-if="isAdmin && !hasPromotions" class="col-span-3 min-w-0"><ProductDiscountEditor :items="discountProducts.filter(p => p.key === `${speaker.variantId ? 'variant' : 'product'}:${speaker.variantId ?? speaker.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                            </div>

                            <div
                                v-for="camera in selectedCameras"
                                :key="camera.key"
                                class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-4 gap-y-2"
                            >
                                <button type="button" class="summary-remove-button" :aria-label="t('actions.remove_product')" @click="toggleCamera(camera.key)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <button
                                        type="button"
                                        class="summary-product-link"
                                        @click="goToSelectedProduct('camera', camera.key)"
                                    >
                                        <span>{{ camera.title }}</span>
                                    </button>
                                    <p class="text-sm text-neutral-500">{{ camera.isDashcam ? 'Dashcam' : t('camera.label') }}</p>
                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold">
                                    {{ camera.price.toFixed(2) }} €
                                </p>
                                <div v-if="isAdmin && !hasPromotions" class="col-span-3 min-w-0"><ProductDiscountEditor :items="discountProducts.filter(p => p.key === `${camera.variantId ? 'variant' : 'product'}:${camera.variantId ?? camera.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                            </div>

                            <div
                                v-for="product in selectedCustomProducts"
                                :key="product.key"
                                class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-4 gap-y-2"
                            >
                                <button type="button" class="summary-remove-button" :aria-label="t('actions.remove_product')" @click="toggleCustomProduct(product.key)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-neutral-100">
                                        {{ product.title }}<span v-if="product.variantTitle"> — {{ displayVariantTitle(product.variantTitle) }}</span>
                                    </p>
                                    <p class="text-sm text-neutral-500">{{ product.sku || product.category }} · {{ funnelCopy.quantity }}: {{ cartQuantity(`custom:${product.key}`) }}</p>

                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold">{{ (product.price * cartQuantity(`custom:${product.key}`)).toFixed(2) }} €</p>
                                <div v-if="isAdmin && !hasPromotions" class="col-span-3 min-w-0"><ProductDiscountEditor :items="discountProducts.filter(p => p.key === `${product.variantId ? 'variant' : 'product'}:${product.variantId ?? product.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                            </div>

                            <div v-if="selectedInstallation" class="flex items-start justify-between gap-4">
                                <button type="button" class="summary-remove-button" :aria-label="t('actions.remove_product')" @click="selectedInstallationKey = null">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <button
                                        type="button"
                                        class="summary-product-link"
                                        @click="goToSelectedProduct('installation', selectedInstallation.key)"
                                    >
                                        <span>{{ selectedInstallation.title }}</span>
                                    </button>
                                    <p class="text-sm text-neutral-500">{{ t('installation.label') }}</p>
                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold">
                                    {{ selectedInstallation.price.toFixed(2) }} €
                                </p>
                            </div>

                            <div v-if="selectedPrecheckMethod === 'installer'" class="flex items-start justify-between gap-4">
                                <button type="button" class="summary-remove-button lg:hidden" :aria-label="t('actions.remove_product')" @click="removePrecheck">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <button type="button" class="summary-product-link lg:hidden" @click="goToPrecheckStep">
                                        {{ t('installation.precheck_installer_summary') }}
                                    </button>
                                    <p class="hidden font-medium text-neutral-100 lg:block">{{ t('installation.precheck_installer_summary') }}</p>
                                </div>
                                <p class="shrink-0 whitespace-nowrap font-semibold text-white">
                                    {{ precheckPrice.toFixed(2) }} €
                                </p>
                            </div>
                        </div>

                    </div>
                    </div>

                    <div ref="quoteTotals" class="mt-2 border-t border-neutral-800 bg-[#121212] pt-2">
                        <div class="shrink-0 rounded-xl border border-neutral-800 bg-neutral-900 p-2.5">
                            <div class="flex items-center justify-between text-sm text-neutral-400">
                                <span>{{ t('quote.subtotal') }}</span>
                                <span>{{ productsSubtotal.toFixed(2) }} €</span>
                            </div>
                            <div
                                v-if="discountAmount > 0"
                                class="mt-2 flex items-center justify-between text-sm text-emerald-400"
                            >
                                <span>{{ discountLabel }}</span>
                                <span>−{{ discountAmount.toFixed(2) }} €</span>
                            </div>
                        <div v-if="customImportTotal > 0" class="mt-2 flex justify-between text-sm text-neutral-400"><span>{{ customQuoteCopy.importTotal }}</span><span>{{ euroFormatter.format(customImportTotal) }}</span></div>
                            <div class="mt-3 flex items-center justify-between gap-3 border-t border-neutral-700 pt-3">
                                <span class="text-base font-semibold text-white">{{ t('quote.estimated_total') }}</span>
                                <span class="shrink-0 whitespace-nowrap text-xl font-bold text-white">
                                    {{ estimatedTotal.toFixed(2) }} €
                                </span>
                            </div>
                            <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-amber-400/50 bg-amber-400/10 px-3 py-3">
                                <span class="text-base font-semibold text-white">{{ t('quote.online_total') }}</span>
                                <span class="shrink-0 whitespace-nowrap text-2xl font-bold text-amber-400">
                                    {{ onlineTotal.toFixed(2) }} €
                                </span>
                            </div>
                            <div v-if="installationCost > 0" class="mt-2 rounded-lg border border-sky-400/30 bg-sky-400/5 px-3 py-3">
                                <div class="flex items-center justify-between gap-4 text-sm text-sky-200">
                                    <span class="font-semibold">{{ t('quote.installation_direct') }}</span>
                                    <span class="shrink-0 whitespace-nowrap text-lg font-bold">{{ installationCost.toFixed(2) }} €</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>

                    <div class="flex shrink-0 flex-col gap-2 pt-2">
                        <div class="flex flex-col items-center justify-center rounded-lg border border-neutral-700 bg-neutral-900/70 px-3 py-2 text-center text-xs font-semibold text-neutral-300">
                            <span class="flex items-center justify-center gap-2">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M10 17h4V5H2v12h3" />
                                    <path d="M14 9h4l4 4v4h-3" />
                                    <circle cx="7.5" cy="17.5" r="2.5" />
                                    <circle cx="16.5" cy="17.5" r="2.5" />
                                </svg>
                                <span>{{ t('quote.home_delivery_title') }}</span>
                            </span>
                            <span>{{ t('quote.home_delivery_estimate') }}</span>
                            <span class="mt-0.5 text-neutral-400">{{ t('quote.shipping_tracking') }}</span>
                        </div>

                        <div class="rounded-lg border border-amber-400/60 bg-amber-400/10 px-3 py-3 text-center">
                            <p class="text-sm font-semibold text-amber-400">{{ t('quote.trust_title') }}</p>
                            <p class="mt-1 text-xs leading-5 text-amber-200/80">{{ t('quote.trust_details') }}</p>
                        </div>

                        <p v-if="usesItalianCheckout" class="text-center text-sm text-amber-300">{{ localCheckoutCopy.shipping }}{{ italianCheckoutIsTest ? (props.locale === 'es' ? ' · Pago de prueba' : ' · Pagamento di prova') : '' }}</p>
                        <p v-if="italianCheckoutError" role="alert" class="text-center text-sm text-red-400">{{ italianCheckoutError }}</p>
                        <label v-if="!usesItalianCheckout" ref="checkoutConsentSection" class="flex cursor-pointer items-start gap-2 rounded-xl border border-neutral-700 px-4 py-4 text-xs leading-5 text-neutral-400 transition" :class="checkoutConsentAttention ? 'bg-amber-400/15 ring-2 ring-amber-400' : 'bg-[#121212]'">
                            <input
                                v-model="checkoutConsentAccepted"
                                type="checkbox"
                                required
                                class="sr-only"
                            />
                            <span
                                class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border transition"
                                :class="checkoutConsentAccepted ? 'border-neutral-400 bg-neutral-300 text-black' : 'border-neutral-600 bg-transparent'"
                                aria-hidden="true"
                            >
                                <svg v-if="checkoutConsentAccepted" class="h-3 w-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="3">
                                    <path d="m4 10 4 4 8-9" />
                                </svg>
                            </span>
                            <span>
                                {{ t('checkout_consent.checkbox') }}
                                <a
                                    :href="isItalianStore ? '/termini-del-servizio' : 'https://www.autoradiocanario.com/policies/terms-of-service'"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ml-1 text-neutral-300 underline underline-offset-2 hover:text-white"
                                    @click.stop
                                >
                                    <br>{{ props.locale === 'es' ? 'Ver condiciones' : props.locale === 'it' ? 'Vedi condizioni' : 'View terms' }}
                                </a>
                            </span>
                        </label>

                        <button
                            type="button"
                            @click="goToCheckout"
                            class="order-2 flex h-12 w-full items-center justify-center rounded-xl bg-amber-400 text-black transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!canCheckout"
                            :aria-label="usesItalianCheckout ? localCheckoutCopy.action : t('actions.add_to_cart')"
                            :title="usesItalianCheckout ? localCheckoutCopy.action : t('actions.add_to_cart')"
                        >
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18M7 15h4" /></svg>
                            <span class="ml-2 text-base font-semibold">{{ cartActionsCopy.buy }}</span>
                        </button>

                        <button
                            type="button"
                            class="order-1 flex h-12 w-full items-center justify-center rounded-xl border border-amber-400 text-amber-400 transition hover:bg-amber-400 hover:text-black disabled:cursor-not-allowed disabled:border-neutral-700 disabled:text-neutral-600"
                            :disabled="!hasSelectedProducts"
                            :aria-label="t('actions.download_quote')"
                            :title="t('actions.download_quote')"
                            @click="downloadQuote"
                        >
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m0 0 5-5m-5 5-5-5M5 21h14" /></svg>
                            <span class="ml-2 text-base font-semibold">{{ cartActionsCopy.download }}</span>
                        </button>
                    </div>
                </aside>

                <div
                    ref="mobileQuoteTotals"
                    class="fixed inset-x-0 bottom-0 z-40 border-t-2 border-amber-400 bg-[#121212]/95 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(216,174,45,0.14)] backdrop-blur lg:hidden"
                >
                    <div class="mx-auto max-w-md space-y-1.5">
                        <div v-if="hasSelectedProducts" class="rounded-lg border border-neutral-800 bg-neutral-900 px-3 py-2">
                            <div class="flex items-center justify-between">
                                <span class="text-base font-semibold text-white">{{ t('quote.online_total') }}</span>
                                <span class="shrink-0 whitespace-nowrap text-xl font-semibold text-amber-400">
                                    {{ onlineTotal.toFixed(2) }} €
                                </span>
                            </div>
                        </div>

                        <div>
                            <button type="button" class="flex h-12 w-full items-center justify-center rounded-lg bg-emerald-600 text-white transition hover:bg-emerald-500 disabled:opacity-35" :disabled="!hasSelectedProducts" :aria-label="funnelCopy.cart" :title="funnelCopy.cart" @click="showCart = true">
                                <span class="relative"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L20.5 8H6" /><circle cx="10" cy="20" r="1" /><circle cx="18" cy="20" r="1" /></svg><span v-if="cartItemCount > 0" class="absolute -right-3 -top-3 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-black leading-none text-white ring-2 ring-emerald-600">{{ cartItemCountLabel }}</span></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <ItalianStoreFooter v-if="isItalianStore" />
        <footer v-else class="w-full max-w-full overflow-x-hidden border-t border-neutral-800 bg-[#121212] text-white">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex flex-col items-center py-14 text-center sm:py-16">
                    <h2 class="text-base font-medium">{{ headerCopy.contact }}</h2>
                    <a
                        :href="`mailto:${footerContact.email}`"
                        class="mt-7 text-sm transition hover:text-amber-400"
                    >
                        {{ footerContact.email }}
                    </a>
                    <a
                        :href="footerContact.whatsappUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-emerald-400 underline decoration-emerald-400/70 underline-offset-4 transition hover:text-emerald-300"
                        :aria-label="`WhatsApp: ${footerContact.phone}`"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12.04 2a9.84 9.84 0 0 0-8.5 14.78L2 22l5.38-1.41A9.96 9.96 0 0 0 12.04 22 10 10 0 0 0 12.04 2Zm0 18.18a8.1 8.1 0 0 1-4.13-1.13l-.3-.18-3.19.84.85-3.1-.2-.32a8.15 8.15 0 1 1 6.97 3.89Zm4.47-6.1c-.24-.12-1.45-.71-1.67-.79-.23-.08-.39-.12-.55.12-.16.25-.63.8-.77.96-.14.17-.29.19-.53.07a6.64 6.64 0 0 1-1.97-1.21 7.38 7.38 0 0 1-1.36-1.7c-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.12-.14.16-.25.24-.41.08-.17.04-.31-.02-.43-.06-.12-.55-1.33-.75-1.82-.2-.48-.4-.41-.55-.42h-.47c-.16 0-.43.06-.65.31-.22.25-.85.83-.85 2.03s.87 2.36.99 2.52c.12.17 1.72 2.63 4.17 3.69.58.25 1.04.4 1.39.51.58.19 1.12.16 1.54.1.47-.07 1.45-.59 1.65-1.16.21-.57.21-1.06.15-1.16-.06-.11-.23-.17-.47-.29Z"/>
                        </svg>
                        <span>WhatsApp · {{ footerContact.phone }}</span>
                    </a>
                    <div class="mt-10 flex items-center gap-6">
                        <a
                            href="https://www.facebook.com/autoradiocanario"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Facebook"
                            class="transition hover:text-amber-400"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M22 12.06C22 6.5 17.52 2 12 2S2 6.5 2 12.06c0 5.02 3.66 9.18 8.44 9.94v-7.03H7.9v-2.91h2.54V9.85c0-2.52 1.5-3.91 3.77-3.91 1.09 0 2.23.2 2.23.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.57v1.89h2.77l-.44 2.91h-2.33V22C18.34 21.24 22 17.08 22 12.06Z"/>
                            </svg>
                        </a>
                        <a
                            href="https://www.instagram.com/autoradiocanario/"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Instagram"
                            class="transition hover:text-amber-400"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="3" width="18" height="18" rx="5"/>
                                <circle cx="12" cy="12" r="4"/>
                                <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
                            </svg>
                        </a>
                    </div>
                </div>

                <div class="border-t border-neutral-800 py-10">
                    <div class="flex flex-col gap-8 lg:flex-row lg:items-end lg:justify-between">
                        <label class="grid w-36 gap-3 text-xs text-neutral-300">
                            Idioma
                            <select
                                :value="locale"
                                class="border border-neutral-500 bg-[#121212] px-4 py-3 text-sm text-white outline-none"
                                @change="changeHeaderLanguage"
                            >
                                <option value="es">Español</option>
                                <option value="en">English</option>
                                <option value="it">Italiano</option>
                            </select>
                        </label>

                        <div class="flex max-w-xl flex-wrap gap-2 lg:justify-end" aria-label="Formas de pago">
                            <span
                                v-for="payment in paymentMethods"
                                :key="payment.name"
                                class="relative inline-flex h-8 w-14 items-center justify-center overflow-hidden rounded-md border border-neutral-300 bg-white px-1.5 shadow-sm"
                                :title="payment.name"
                            >
                                <span class="text-center text-[8px] font-bold leading-none text-neutral-800">{{ payment.fallback }}</span>
                                <img
                                    :src="`https://cdn.simpleicons.org/${payment.icon}/${payment.color}`"
                                    :alt="payment.name"
                                    class="absolute inset-0 h-full w-full bg-white object-contain p-1.5"
                                    loading="lazy"
                                    @error="($event.currentTarget as HTMLImageElement).remove()"
                                />
                            </span>
                        </div>
                    </div>

                    <div class="mt-10 flex flex-wrap items-center gap-x-3 gap-y-2 text-[11px] text-neutral-400">
                        <span>© {{ currentYear }}, AutoRadioCanario</span>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/privacy-policy" class="hover:text-white">Política de privacidad</a>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/refund-policy" class="hover:text-white">Política de reembolso</a>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/terms-of-service" class="hover:text-white">Términos del servicio</a>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/shipping-policy" class="hover:text-white">Política de envío</a>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/contact-information" class="hover:text-white">Información de contacto</a>
                        <span>·</span>
                        <a href="https://www.autoradiocanario.com/policies/legal-notice" class="hover:text-white">Aviso legal</a>
                    </div>
                </div>
            </div>

            <div class="bg-[#334fb4] px-4 py-12 text-center text-[11px] text-black/80 sm:py-16">
                By Escuelasoft N0439887
            </div>
        </footer>

        <div
            v-if="variantPickerVehicle"
            class="fixed inset-0 z-[95] overflow-y-auto bg-[#0b0b0b] text-white"
            role="dialog"
            aria-modal="true"
            :aria-label="funnelCopy.choose"
        >
            <div class="mx-auto min-h-full max-w-4xl px-4 py-6 sm:px-8 sm:py-10">
                <div class="flex items-center justify-between gap-4 border-b border-neutral-800 pb-5">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-amber-400">{{ funnelCopy.choose }}</p>
                        <h2 class="mt-2 text-xl font-bold sm:text-3xl">{{ variantPickerVehicle.title }}</h2>
                    </div>
                    <button type="button" class="shrink-0 rounded-full border border-neutral-600 px-4 py-2 text-sm font-semibold hover:border-white" @click="closeVariantPicker">✕</button>
                </div>
                <button type="button" class="mt-4 rounded-lg border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black" @click="setConfiguratorMode(isSpecificMode ? 'universal' : 'specific')">
                    {{ isSpecificMode ? t('mode.go_universal') : t('mode.go_specific') }}
                </button>
                <div class="mt-6 grid gap-3">
                    <template v-for="variant in visibleScreenVariants(variantPickerVehicle)" :key="variant.id">
                        <div
                            v-for="choice in screenVariantChoices(variant)"
                            :key="choice.id"
                            class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 rounded-xl border p-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center"
                            :class="isScreenChoiceOverBudget(choice)
                                ? 'border-neutral-800 bg-neutral-900 text-neutral-500'
                                : isScreenChoiceSelected(choice)
                                    ? 'border-emerald-400 bg-emerald-400/10 ring-1 ring-emerald-400'
                                    : 'border-neutral-700 bg-[#121212]'"
                        >
                            <div class="col-span-2 min-w-0 sm:col-span-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">{{ displayVariantTitle(choice.title) }}</span>
                                    <span v-if="choice.color" class="text-sm text-neutral-400">· {{ choice.color }}</span>
                                    <span v-if="isRecommendedScreenVariant(variantPickerVehicle, variant)" class="rounded bg-emerald-400 px-2 py-1 text-[10px] font-black uppercase text-black">{{ t('screen.recommended') }}</span>
                                </div>
                                <p class="mt-1 text-lg font-bold text-amber-400"><PromotionPrice :price="choice.price" :percentage="promotionForProduct(variantPickerVehicle.id, choice.id)?.discountPercent" :christmas-discount-cents="promotionForProduct(variantPickerVehicle.id, choice.id)?.christmasDiscountCents" :locale="props.locale" /></p>
                            </div>
                            <button
                                type="button"
                                class="min-w-0 rounded-lg px-3 py-3 text-sm font-bold transition disabled:cursor-not-allowed disabled:bg-neutral-700 disabled:text-neutral-400 sm:px-5 sm:text-base"
                                :class="isScreenChoiceSelected(choice) ? 'border border-red-500 bg-red-500/10 text-red-300 hover:bg-red-500 hover:text-white' : 'bg-amber-400 text-black hover:bg-amber-300'"
                                :disabled="isScreenChoiceOverBudget(choice)"
                                @click="toggleScreenChoiceInCart(choice)"
                            >
                                {{ isScreenChoiceSelected(choice) ? funnelCopy.remove : funnelCopy.add }}
                            </button>
                            <label class="flex shrink-0 items-center justify-end gap-1.5" :class="isScreenChoiceSelected(choice) ? '' : 'pointer-events-none opacity-35'">
                                <span class="sr-only">{{ funnelCopy.quantity }}</span>
                                <input
                                    type="number"
                                    min="1"
                                    inputmode="numeric"
                                    class="h-12 w-16 rounded-lg border border-neutral-600 bg-black px-1 text-center text-lg font-bold text-white outline-none focus:border-emerald-400 sm:w-20 sm:px-2"
                                    :value="cartQuantity(`screen:${choice.id}`)"
                                    :disabled="!isScreenChoiceSelected(choice)"
                                    @change="setCartQuantityFromInput(`screen:${choice.id}`, $event)"
                                />
                                <span class="grid gap-1">
                                    <button type="button" class="flex h-[22px] w-8 items-center justify-center rounded border border-neutral-600 text-xs hover:border-emerald-400" :disabled="!isScreenChoiceSelected(choice)" @click="setCartQuantity(`screen:${choice.id}`, cartQuantity(`screen:${choice.id}`) + 1)">▲</button>
                                    <button type="button" class="flex h-[22px] w-8 items-center justify-center rounded border border-neutral-600 text-xs hover:border-emerald-400" :disabled="!isScreenChoiceSelected(choice)" @click="setCartQuantity(`screen:${choice.id}`, cartQuantity(`screen:${choice.id}`) - 1)">▼</button>
                                </span>
                            </label>
                        </div>
                    </template>
                </div>
                <div class="sticky bottom-0 z-10 -mx-4 mt-10 border-t border-neutral-800 bg-[#0b0b0b]/95 px-4 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-[0_-15px_35px_rgba(0,0,0,0.55)] backdrop-blur sm:-mx-8 sm:px-8">
                    <div class="mx-auto grid max-w-2xl gap-2 sm:grid-cols-[auto_1fr]">
                        <button type="button" class="order-2 flex h-12 items-center justify-center rounded-xl bg-emerald-600 px-5 text-white transition hover:bg-emerald-500" :aria-label="funnelCopy.cart" @click="openCartFromVariantPicker">
                            <span class="relative"><svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L20.5 8H6" /><circle cx="10" cy="20" r="1" /><circle cx="18" cy="20" r="1" /></svg><span v-if="cartItemCount > 0" class="absolute -right-3 -top-3 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-black leading-none text-white ring-2 ring-emerald-600">{{ cartItemCountLabel }}</span></span>
                        </button>
                        <button type="button" class="order-1 flex h-12 items-center justify-center rounded-xl bg-[#334fb4] text-white transition hover:bg-[#405dc7]" :aria-label="funnelCopy.back" :title="funnelCopy.back" @click="returnToConfigurator"><svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg></button>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="cameraVariantPicker"
            class="fixed inset-0 z-[95] overflow-y-auto bg-[#0b0b0b] text-white"
            role="dialog"
            aria-modal="true"
            :aria-label="funnelCopy.choose"
        >
            <div class="mx-auto min-h-full max-w-4xl px-4 py-6 sm:px-8 sm:py-10">
                <div class="flex items-center justify-between gap-4 border-b border-neutral-800 pb-5">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-amber-400">{{ funnelCopy.choose }}</p>
                        <h2 class="mt-2 text-xl font-bold sm:text-3xl">{{ cameraVariantPicker.productTitle ?? cameraVariantPicker.title }}</h2>
                    </div>
                    <button type="button" class="shrink-0 rounded-full border border-neutral-600 px-4 py-2 text-sm font-semibold hover:border-white" @click="closeCameraVariantPicker">✕</button>
                </div>

                <div class="mt-6 grid gap-3">
                    <div
                        v-for="variant in cameraVariantPicker.variants"
                        :key="variant.id"
                        class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 rounded-xl border p-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center"
                        :class="isCameraVariantSelected(cameraVariantPicker, variant)
                            ? 'border-emerald-400 bg-emerald-400/10 ring-1 ring-emerald-400'
                            : 'border-neutral-700 bg-[#121212]'"
                    >
                        <div class="col-span-2 min-w-0 sm:col-span-1">
                            <p class="font-semibold">{{ displayVariantTitle(variant.title) }}</p>
                            <p v-if="variant.sku" class="mt-1 text-sm text-neutral-400">{{ variant.sku }}</p>
                            <p class="mt-1 text-lg font-bold text-amber-400">{{ variant.price.toFixed(2) }} €</p>
                        </div>
                        <button
                            type="button"
                            class="min-w-0 rounded-lg px-3 py-3 text-sm font-bold transition sm:px-5 sm:text-base"
                            :class="isCameraVariantSelected(cameraVariantPicker, variant)
                                ? 'border border-red-500 bg-red-500/10 text-red-300 hover:bg-red-500 hover:text-white'
                                : 'bg-amber-400 text-black hover:bg-amber-300'"
                            @click="toggleCameraVariantInCart(cameraVariantPicker, variant)"
                        >
                            {{ isCameraVariantSelected(cameraVariantPicker, variant) ? funnelCopy.remove : funnelCopy.add }}
                        </button>
                        <label class="flex shrink-0 items-center justify-end gap-1.5" :class="isCameraVariantSelected(cameraVariantPicker, variant) ? '' : 'pointer-events-none opacity-35'">
                            <span class="sr-only">{{ funnelCopy.quantity }}</span>
                            <input
                                type="number"
                                min="1"
                                inputmode="numeric"
                                class="h-12 w-16 rounded-lg border border-neutral-600 bg-black px-1 text-center text-lg font-bold text-white outline-none focus:border-emerald-400 sm:w-20"
                                :value="cartQuantity(`camera:${cameraVariantPicker.key}`)"
                                :disabled="!isCameraVariantSelected(cameraVariantPicker, variant)"
                                @change="setCartQuantityFromInput(`camera:${cameraVariantPicker.key}`, $event)"
                            />
                            <span class="grid gap-1">
                                <button type="button" class="flex h-[22px] w-8 items-center justify-center rounded border border-neutral-600 text-xs hover:border-emerald-400" :disabled="!isCameraVariantSelected(cameraVariantPicker, variant)" @click="setCartQuantity(`camera:${cameraVariantPicker.key}`, cartQuantity(`camera:${cameraVariantPicker.key}`) + 1)">▲</button>
                                <button type="button" class="flex h-[22px] w-8 items-center justify-center rounded border border-neutral-600 text-xs hover:border-emerald-400" :disabled="!isCameraVariantSelected(cameraVariantPicker, variant)" @click="setCartQuantity(`camera:${cameraVariantPicker.key}`, cartQuantity(`camera:${cameraVariantPicker.key}`) - 1)">▼</button>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="sticky bottom-0 z-10 -mx-4 mt-10 border-t border-neutral-800 bg-[#0b0b0b]/95 px-4 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-[0_-15px_35px_rgba(0,0,0,0.55)] backdrop-blur sm:-mx-8 sm:px-8">
                    <div class="mx-auto grid max-w-2xl gap-2 sm:grid-cols-[auto_1fr]">
                        <button type="button" class="order-2 flex h-12 items-center justify-center rounded-xl bg-emerald-600 px-5 text-white transition hover:bg-emerald-500" :aria-label="funnelCopy.cart" @click="openCartFromVariantPicker">
                            <span class="relative"><svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L20.5 8H6" /><circle cx="10" cy="20" r="1" /><circle cx="18" cy="20" r="1" /></svg><span v-if="cartItemCount > 0" class="absolute -right-3 -top-3 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-black leading-none text-white ring-2 ring-emerald-600">{{ cartItemCountLabel }}</span></span>
                        </button>
                        <button type="button" class="order-1 flex h-12 items-center justify-center rounded-xl bg-[#334fb4] text-white transition hover:bg-[#405dc7]" :aria-label="funnelCopy.back" :title="funnelCopy.back" @click="closeCameraVariantPicker"><svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg></button>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="showCart" class="fixed inset-x-0 top-0 z-[96] flex h-dvh flex-col overflow-hidden bg-[#0b0b0b] text-white" role="dialog" aria-modal="true" :aria-label="funnelCopy.cartTitle">
            <div ref="cartScroll" class="mx-auto min-h-0 w-full max-w-3xl flex-1 overflow-y-auto overscroll-contain px-4 py-6 sm:px-8 sm:py-10" @scroll.passive="showCartScrollHint = false">
                <div class="flex items-center justify-between border-b border-neutral-800 pb-5">
                    <h2 class="text-2xl font-bold sm:text-3xl">{{ funnelCopy.cartTitle }}</h2>
                    <button type="button" class="rounded-full border border-neutral-600 px-4 py-2 text-sm font-semibold hover:border-white" @click="showCart = false">✕</button>
                </div>
                <button type="button" class="mt-4 rounded-lg border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-400 transition hover:bg-amber-400 hover:text-black" @click="setConfiguratorMode(isSpecificMode ? 'universal' : 'specific')">
                    {{ isSpecificMode ? t('mode.go_universal') : t('mode.go_specific') }}
                </button>
                <div v-if="isSpecificMode && selectedBrand" class="mt-6 overflow-hidden rounded-2xl border border-neutral-800 bg-[#121212]">
                    <div class="flex items-center justify-center gap-3 border-b border-neutral-800 p-4">
                        <img v-if="selectedBrandImageUrl && failedBrandImage !== selectedBrandImageUrl" :src="selectedBrandImageUrl" :alt="selectedBrand" class="h-14 w-24 object-contain" @error="failedBrandImage = selectedBrandImageUrl" />
                        <p class="text-sm uppercase tracking-wider text-neutral-500">{{ selectedBrand }}</p>
                        <p v-if="selectedModel" class="text-xl font-bold">{{ displayVehicleModel(selectedModel) }}</p>
                        <p v-if="selectedYear" class="text-neutral-400">{{ selectedYear }}</p>
                    </div>
                    <button v-if="selectedVehicleImageUrl && failedVehicleImage !== selectedVehicleImageUrl" type="button" class="flex h-52 w-full items-center justify-center p-3 sm:h-64" @click="openImageZoom(selectedVehicleImageUrl, `${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`)">
                        <img :src="selectedVehicleImageUrl" :alt="`${selectedBrand} ${displayVehicleModel(selectedModel)} ${selectedYear}`" class="h-full w-full object-contain" @error="failedVehicleImage = selectedVehicleImageUrl" />
                    </button>
                </div>
                <p class="mt-7 text-sm font-semibold uppercase tracking-[0.24em] text-amber-400">{{ t('quote.title') }}</p>
                <div v-if="customDiscount || activeDiscount || nextDiscount" class="mt-4 rounded-xl border px-4 py-3 text-sm" :class="customDiscount || activeDiscount ? 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300' : 'border-amber-400/50 bg-amber-400/10 text-amber-300'">
                    <template v-if="customDiscount">{{ discountLabel }}</template>
                    <template v-else-if="activeDiscount">{{ automaticDiscountAppliedMessage(activeDiscount) }}</template>
                    <template v-else-if="nextDiscount">{{ automaticDiscountRemainingMessage(nextDiscount) }}</template>
                </div>
                <p v-if="!hasSelectedProducts" class="py-16 text-center text-neutral-400">{{ funnelCopy.empty }}</p>
                <div v-else class="mt-6 space-y-3">
                    <div v-for="screen in selectedScreens" :key="`cart-screen-${screen.id}`" class="grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-3">
                        <div class="flex h-[76px] w-[76px] items-center justify-center overflow-hidden rounded-lg border border-neutral-700 bg-black"><img v-if="screen.image || vehicleForScreenVariant(screen.id)?.image" :src="screen.image || vehicleForScreenVariant(screen.id)?.image || ''" alt="" class="h-full w-full object-contain" /></div>
                        <div class="min-w-0"><CartProductTitle :title="vehicleForScreenVariant(screen.id)?.title ?? ''" :fallback="cartVehicleTitle(t('screen.label'))" /><p class="truncate text-sm text-neutral-400">{{ displayVariantTitle(screen.title) }}</p><p class="mt-1 font-bold text-amber-400">{{ (screen.price * cartQuantity(`screen:${screen.id}`)).toFixed(2) }} €</p></div>
                        <button type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-neutral-600 bg-neutral-900 text-white transition hover:border-red-400 hover:text-red-400" :aria-label="t('actions.remove_product')" @click="removeSelectedScreen(screen.id)"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg></button>
                        <div v-if="!singleQuantity(`screen:${screen.id}`)" class="flex items-center justify-end gap-2"><span class="mr-1 text-xs text-neutral-500">{{ funnelCopy.quantity }}</span><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`screen:${screen.id}`, cartQuantity(`screen:${screen.id}`) - 1)">−</button><span class="w-6 text-center font-bold">{{ cartQuantity(`screen:${screen.id}`) }}</span><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`screen:${screen.id}`, cartQuantity(`screen:${screen.id}`) + 1)">+</button></div>
                    <ProductDiscountEditor v-if="isAdmin && !hasPromotions" :items="discountProducts.filter(p => p.key === `variant:${screen.id}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                    <div v-for="camera in selectedCameras" :key="`cart-camera-${camera.key}`" class="grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-3"><div class="flex h-[76px] w-[76px] items-center justify-center overflow-hidden rounded-lg border border-neutral-700 bg-black"><img v-if="camera.image" :src="camera.image" alt="" class="h-full w-full object-contain" /></div><div class="min-w-0"><CartProductTitle :title="camera.title" :fallback="camera.isDashcam ? '' : cartVehicleTitle(t('camera.label'))" /><p class="mt-1 text-amber-400">{{ (camera.price * cartQuantity(`camera:${camera.key}`)).toFixed(2) }} €</p></div><button type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-neutral-600 bg-neutral-900 text-white hover:text-red-400" @click="toggleCamera(camera.key)"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg></button><div v-if="!singleQuantity(`camera:${camera.key}`)" class="flex items-center justify-end gap-2"><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`camera:${camera.key}`, cartQuantity(`camera:${camera.key}`) - 1)">−</button><b class="w-6 text-center">{{ cartQuantity(`camera:${camera.key}`) }}</b><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`camera:${camera.key}`, cartQuantity(`camera:${camera.key}`) + 1)">+</button></div><ProductDiscountEditor v-if="isAdmin && !hasPromotions" :items="discountProducts.filter(p => p.key === `${camera.variantId ? 'variant' : 'product'}:${camera.variantId ?? camera.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                    <div v-for="speaker in selectedSpeakers" :key="`cart-speaker-${speaker.key}`" class="grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-3"><div class="flex h-[76px] w-[76px] items-center justify-center overflow-hidden rounded-lg border border-neutral-700 bg-black"><img v-if="speaker.image" :src="speaker.image" alt="" class="h-full w-full object-contain" /></div><div class="min-w-0"><CartProductTitle :title="speaker.productTitle" :fallback="cartVehicleTitle(t('speaker.label'))" /><p v-if="speaker.title !== speaker.productTitle" class="truncate text-sm text-neutral-400">{{ speaker.title }}</p><p class="mt-1 text-amber-400">{{ (speaker.price * cartQuantity(`speaker:${speaker.key}`)).toFixed(2) }} €</p></div><button type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-neutral-600 bg-neutral-900 text-white hover:text-red-400" @click="toggleSpeaker(speaker.key)"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg></button><div v-if="!singleQuantity(`speaker:${speaker.key}`)" class="flex items-center justify-end gap-2"><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`speaker:${speaker.key}`, cartQuantity(`speaker:${speaker.key}`) - 1)">−</button><b class="w-6 text-center">{{ cartQuantity(`speaker:${speaker.key}`) }}</b><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`speaker:${speaker.key}`, cartQuantity(`speaker:${speaker.key}`) + 1)">+</button></div><ProductDiscountEditor v-if="isAdmin && !hasPromotions" :items="discountProducts.filter(p => p.key === `${speaker.variantId ? 'variant' : 'product'}:${speaker.variantId ?? speaker.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                    <div v-for="product in selectedCustomProducts" :key="`cart-custom-${product.key}`" class="grid grid-cols-[auto_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-4 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:items-center"><button type="button" @click="toggleCustomProduct(product.key)">🗑</button><div class="min-w-0"><CartProductTitle :title="product.title" :fallback="cartVehicleTitle(product.category)" /><p class="text-amber-400">{{ (product.price * cartQuantity(`custom:${product.key}`)).toFixed(2) }} €</p></div><div v-if="!singleQuantity(`custom:${product.key}`)" class="col-span-2 flex items-center justify-end gap-2 sm:col-span-1"><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) - 1)">−</button><b class="w-6 text-center">{{ cartQuantity(`custom:${product.key}`) }}</b><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) + 1)">+</button></div><ProductDiscountEditor v-if="isAdmin && !hasPromotions" :items="discountProducts.filter(p => p.key === `${product.variantId ? 'variant' : 'product'}:${product.variantId ?? product.productId}`)" :discounts="productDiscounts" :applied="selectedProductDiscounts" :labels="adminDiscountCopy" :remove-label="funnelCopy.remove" @change="setProductDiscount" @remove="delete productDiscounts[$event]" /></div>
                    <div v-if="selectedInstallation" class="grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-3"><div class="relative flex h-[76px] w-[76px] items-center justify-center overflow-hidden rounded-lg bg-amber-400"><img  :src="selectedInstallation.image || '/images/icons/installation-tools.png'" :alt="stepContextLabel('installation')" class="h-full w-full object-cover" /></div><div class="min-w-0"><CartProductTitle :title="selectedInstallation.title" :fallback="cartVehicleTitle(t('installation.label'))" /><p class="mt-1 text-amber-400">{{ (selectedInstallation.price * cartQuantity(`installation:${selectedInstallation.key}`)).toFixed(2) }} €</p></div><button type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-neutral-600 bg-neutral-900 text-white transition hover:border-red-400 hover:text-red-400" :aria-label="t('actions.remove_product')" @click="selectedInstallationKey = null"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg></button><div class="flex items-center justify-end gap-2"><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`installation:${selectedInstallation.key}`, cartQuantity(`installation:${selectedInstallation.key}`) - 1)">−</button><b class="w-6 text-center">{{ cartQuantity(`installation:${selectedInstallation.key}`) }}</b><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity(`installation:${selectedInstallation.key}`, cartQuantity(`installation:${selectedInstallation.key}`) + 1)">+</button></div></div>
                    <div v-if="selectedPrecheckMethod === 'installer'" class="grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-neutral-800 bg-[#121212] p-3">
                        <div class="flex h-[76px] w-[76px] items-center justify-center rounded-lg bg-amber-400 text-black">
                            <svg class="h-12 w-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="m8 12 2.6 2.6L16.5 9" /></svg>
                        </div>
                        <div class="min-w-0"><CartProductTitle :title="t('installation.precheck_installer_title')" :fallback="cartVehicleTitle(t('installation.precheck_installer_title'))" /><p class="mt-1 text-amber-400">{{ ((precheckProduct?.price ?? 25) * cartQuantity('precheck:installer')).toFixed(2) }} €</p></div>
                        <button type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-neutral-600 bg-neutral-900 text-white transition hover:border-red-400 hover:text-red-400" :aria-label="t('actions.remove_product')" @click="selectedPrecheckMethod = null"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" /></svg></button>
                        <div class="flex items-center justify-end gap-2"><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity('precheck:installer', cartQuantity('precheck:installer') - 1)">−</button><b class="w-6 text-center">{{ cartQuantity('precheck:installer') }}</b><button type="button" class="h-9 w-9 rounded border border-neutral-600" @click="setCartQuantity('precheck:installer', cartQuantity('precheck:installer') + 1)">+</button></div>
                    </div>
                </div>
                <div v-if="hasSelectedProducts" class="mt-8 space-y-5 border-t border-neutral-800 pt-5">
                    <div class="rounded-xl border border-neutral-800 bg-[#121212] p-4">
                        <div class="flex justify-between text-neutral-400"><span>{{ hasPromotions ? 'Prezzo di listino' : t('quote.subtotal') }}</span><span>{{ productsSubtotal.toFixed(2) }} €</span></div>
                        <div v-if="discountAmount > 0" class="mt-3 flex justify-between text-emerald-400"><span>{{ hasPromotions ? `Sconto · ${discountLabel}` : discountLabel }}</span><span>−{{ discountAmount.toFixed(2) }} €</span></div>
                        <div v-if="customImportTotal > 0" class="mt-2 flex justify-between text-sm text-neutral-400"><span>{{ customQuoteCopy.importTotal }}</span><span>{{ euroFormatter.format(customImportTotal) }}</span></div>
                        <div class="mt-4 flex items-center justify-between border-t border-neutral-700 pt-4"><span class="text-lg font-bold">{{ t('quote.estimated_total') }}</span><span class="text-2xl font-bold">{{ estimatedTotal.toFixed(2) }} €</span></div>
                        <div v-if="installationCost > 0" class="mt-3 flex justify-between rounded-lg border border-sky-400/30 bg-sky-400/5 px-3 py-3 text-sky-200"><span>{{ t('quote.installation_direct') }}</span><b>{{ installationCost.toFixed(2) }} €</b></div>
                    </div>

                    <div class="rounded-xl border border-neutral-700 bg-[#121212] px-4 py-3 text-center text-sm font-semibold text-neutral-300">
                        <p>🚚 &nbsp;{{ t('quote.home_delivery_title') }}</p><p>{{ t('quote.home_delivery_estimate') }}</p><p class="text-xs text-neutral-400">{{ t('quote.shipping_tracking') }}</p>
                    </div>
                    <div class="rounded-xl border border-amber-400/60 bg-amber-400/10 px-4 py-4 text-center"><p class="font-semibold text-amber-400">{{ t('quote.trust_title') }}</p><p class="mt-2 text-sm leading-6 text-amber-200/80">{{ t('quote.trust_details') }}</p></div>

                    <p v-if="usesItalianCheckout" class="text-center text-sm text-amber-300">{{ localCheckoutCopy.shipping }}{{ italianCheckoutIsTest ? (props.locale === 'es' ? ' · Pago de prueba' : ' · Pagamento di prova') : '' }}</p>
                        <p v-if="italianCheckoutError" role="alert" class="text-center text-sm text-red-400">{{ italianCheckoutError }}</p>
                        <label v-if="!usesItalianCheckout" ref="cartCheckoutConsentSection" class="flex cursor-pointer items-start gap-3 rounded-xl border border-neutral-700 px-4 py-4 text-sm leading-6 text-neutral-400 transition" :class="checkoutConsentAttention ? 'bg-amber-400/15 ring-2 ring-amber-400' : 'bg-[#121212]'">
                        <input v-model="checkoutConsentAccepted" type="checkbox" class="mt-1 h-4 w-4 shrink-0 accent-amber-400" />
                        <span>{{ t('checkout_consent.checkbox') }} <a :href="isItalianStore ? '/termini-del-servizio' : 'https://www.autoradiocanario.com/policies/terms-of-service'" target="_blank" rel="noopener noreferrer" class="block text-neutral-300 underline">{{ props.locale === 'es' ? 'Ver condiciones' : props.locale === 'it' ? 'Vedi condizioni' : 'View terms' }}</a></span>
                    </label>


                </div>
            </div>
            <div class="z-10 mx-auto flex w-full max-w-3xl shrink-0 flex-col gap-2 bg-[#0b0b0b]/95 px-4 pt-0 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-15px_35px_rgba(0,0,0,0.55)] backdrop-blur sm:px-8">
                <p v-if="showCartScrollHint" class="order-first pt-2 text-center text-sm leading-5 text-amber-300 lg:hidden">{{ cartScrollHint }}</p>
                <hr class="order-first -mx-4 border-0 border-t-2 border-amber-400 sm:-mx-8" />
                <div class="order-0 flex items-center justify-between rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2"><span class="text-sm font-bold text-white">{{ t('quote.online_total') }}</span><span class="shrink-0 whitespace-nowrap text-xl font-bold text-amber-400">{{ onlineTotal.toFixed(2) }} €</span></div>
                <button type="button" class="order-4 flex h-11 w-full items-center justify-center gap-2 rounded-lg text-base font-semibold bg-amber-400 text-black transition hover:bg-amber-300 disabled:opacity-50" :disabled="!canCheckout" :aria-label="cartActionsCopy.buy" :title="cartActionsCopy.buy" @click="goToCheckout"><svg class="h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18M7 15h4" /></svg><span>{{ cartActionsCopy.buy }}</span></button>
                <button type="button" class="order-2 flex h-11 w-full items-center justify-center gap-2 rounded-lg text-base font-semibold border border-amber-400 text-amber-400 transition hover:bg-amber-400 hover:text-black" :aria-label="t('actions.download_quote')" :title="t('actions.download_quote')" @click="downloadQuote"><svg class="h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m0 0 5-5m-5 5-5-5M5 21h14" /></svg><span>{{ cartActionsCopy.download }}</span></button>
                <button type="button" class="order-5 flex h-11 w-full items-center justify-center rounded-lg bg-[#334fb4] text-white transition hover:bg-[#405dc7]" :aria-label="funnelCopy.back" :title="funnelCopy.back" @click="returnToConfigurator"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg></button>
            </div>
        </div>

        <div
            v-if="showCheckoutConsentWarning"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
            role="alertdialog"
            aria-modal="true"
            @click.self="dismissCheckoutConsentWarning"
        >
            <section class="w-full max-w-sm rounded-2xl border border-neutral-700 bg-[#181818] p-6 shadow-2xl">
                <button
                    type="button"
                    class="w-full rounded-lg bg-amber-400 px-4 py-3 text-sm font-semibold text-black transition hover:bg-amber-300"
                    @click="dismissCheckoutConsentWarning"
                >
                    {{ t('checkout_consent.dismiss') }}
                </button>
            </section>
        </div>

        <div
            v-if="pendingCameraSelection"
            class="fixed inset-0 z-[85] flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
            role="alertdialog"
            aria-modal="true"
            @click.self="pendingCameraSelection = null"
        >
            <section class="w-full max-w-md rounded-2xl border border-neutral-700 bg-[#181818] p-6 shadow-2xl">
                <h2 class="text-xl font-semibold text-white">{{ t('budget.camera_title') }}</h2>
                <p class="mt-3 text-sm leading-6 text-neutral-300">
                    {{ t('budget.camera_message', { amount: pendingCameraSelection.overage.toFixed(2) }) }}
                </p>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" class="rounded-lg border border-neutral-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-neutral-800" @click="pendingCameraSelection = null">
                        {{ t('budget.cancel') }}
                    </button>
                    <button type="button" class="rounded-lg bg-amber-400 px-4 py-3 text-sm font-semibold text-black transition hover:bg-amber-300" @click="confirmCameraOverBudget">
                        {{ t('budget.proceed') }}
                    </button>
                </div>
            </section>
        </div>

        <div
            v-if="isAdmin && showCustomQuoteModal"
            class="fixed inset-0 z-[60] flex items-center justify-center bg-black/75 p-4"
            @click.self="showCustomQuoteModal = false"
        >
            <section class="flex max-h-[90vh] w-full max-w-3xl flex-col rounded-2xl border border-neutral-700 bg-[#121212] p-6 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-xl font-semibold text-white">{{ customQuoteCopy.title }}</h2>
                        <p class="mt-1 text-sm text-neutral-400">{{ customQuoteCopy.help }}</p>
                    </div>
                    <button type="button" class="rounded-md px-2 py-1 text-neutral-400 hover:bg-neutral-800 hover:text-white" @click="showCustomQuoteModal = false">✕</button>
                </div>

                <input
                    v-model="customProductSearch"
                    type="search"
                    autofocus
                    class="mt-5 rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white placeholder:text-neutral-500"
                    :placeholder="customQuoteCopy.search"
                />

                <div v-if="selectedCustomProducts.length" class="mt-4 rounded-xl border border-amber-400/40 bg-amber-400/5 p-3">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-amber-400">
                        {{ customQuoteCopy.selected }} · {{ selectedCustomProducts.length }}
                    </p>
                    <div class="max-h-64 space-y-3 overflow-y-auto">
                        <div v-for="product in selectedCustomProducts" :key="`selected-${product.key}`" class="flex flex-wrap items-center gap-3 rounded-lg bg-neutral-800 px-3 py-2 text-xs text-white">
                            <span class="max-w-64 truncate">{{ product.title }}<template v-if="product.variantTitle"> — {{ displayVariantTitle(product.variantTitle) }}</template></span>
                            <div v-if="!singleQuantity(`custom:${product.key}`)" class="flex items-center gap-2">
                                <span>{{ funnelCopy.quantity }}</span>
                                <button type="button" class="h-9 w-9 rounded border border-neutral-600 disabled:opacity-40" :disabled="cartQuantity(`custom:${product.key}`) <= 1" :aria-label="`− ${product.title}`" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) - 1)">−</button>
                                <input type="number" min="1" step="1" class="w-16 rounded border border-neutral-600 bg-neutral-900 p-2 text-center" :aria-label="funnelCopy.quantity" :value="cartQuantity(`custom:${product.key}`)" @change="setCartQuantityFromInput(`custom:${product.key}`, $event)" />
                                <button type="button" class="h-9 w-9 rounded border border-neutral-600" :aria-label="`+ ${product.title}`" @click="setCartQuantity(`custom:${product.key}`, cartQuantity(`custom:${product.key}`) + 1)">+</button>
                            </div>

                            <span class="font-semibold text-amber-400">{{ euroFormatter.format(product.price * cartQuantity(`custom:${product.key}`)) }}</span>
                            <button type="button" class="text-neutral-400 hover:text-red-400" :aria-label="customQuoteCopy.remove" @click="toggleCustomProduct(product.key)">✕</button>
                        </div>
                    </div>
                </div>

                <label v-if="selectedCustomProducts.length" class="mt-4 flex items-center justify-between gap-3 text-sm text-white">
                    <span>{{ customQuoteCopy.importTotal }} (€)</span>
                    <input type="number" min="0" max="999999.99" step="0.01" inputmode="decimal" class="w-32 rounded border border-neutral-600 bg-neutral-900 p-2" :value="customImportAmount" @change="setCustomImportAmount($event)" />
                </label>

                <div class="quote-scrollbar quote-summary-scrollbar mt-4 min-h-0 flex-1 space-y-2 overflow-y-auto pr-3">
                    <div
                        v-for="product in filteredCustomProducts"
                        :key="product.key"
                        class="flex items-center gap-4 rounded-xl border p-3 transition"
                        :class="selectedCustomProductKeys.includes(product.key) ? 'border-amber-400 bg-amber-400/10' : 'border-neutral-800 bg-neutral-900 hover:border-neutral-600'"
                    >
                        <img v-if="product.image" :src="product.image" alt="" class="h-12 w-12 rounded-md bg-white object-contain" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-white">{{ product.title }}</p>
                            <p class="truncate text-xs text-neutral-400">
                                {{ [displayVariantTitle(product.variantTitle), product.sku, product.category].filter(Boolean).join(' · ') }}
                            </p>
                        </div>
                        <span class="shrink-0 font-semibold text-amber-400">{{ product.price.toFixed(2) }} €</span>
                        <button
                            type="button"
                            class="w-24 shrink-0 rounded-lg px-3 py-2 text-xs font-semibold transition"
                            :class="selectedCustomProductKeys.includes(product.key) ? 'border border-neutral-600 bg-neutral-800 text-neutral-300 hover:border-red-400 hover:text-red-400' : 'bg-amber-400 text-black hover:bg-amber-300'"
                            @click="toggleCustomProduct(product.key)"
                        >
                            {{ selectedCustomProductKeys.includes(product.key) ? customQuoteCopy.added : customQuoteCopy.add }}
                        </button>
                    </div>
                    <p v-if="customProductsLoading" class="py-10 text-center text-sm text-neutral-500">…</p>
                    <p v-else-if="filteredCustomProducts.length === 0" class="py-10 text-center text-sm text-neutral-500">{{ customQuoteCopy.empty }}</p>
                </div>

                <div class="mt-5 flex items-center justify-between border-t border-neutral-800 pt-5">
                    <span class="text-sm text-neutral-400">{{ customQuoteCopy.selected }}: {{ selectedCustomProductKeys.length }}</span>
                    <div class="flex gap-3">
                        <button type="button" class="rounded-lg border border-neutral-700 px-4 py-2 text-sm text-neutral-300 hover:bg-neutral-900" @click="showCustomQuoteModal = false">{{ customQuoteCopy.cancel }}</button>
                        <button type="button" :disabled="selectedCustomProductKeys.length === 0" class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-black hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-40" @click="completeCustomQuote">{{ customQuoteCopy.create }}</button>
                    </div>
                </div>
            </section>
        </div>

        <div
            v-if="isAdmin && showQuoteModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
            @click.self="showQuoteModal = false"
        >
            <section class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-neutral-700 bg-[#121212] p-6 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-xl font-semibold text-white">{{ canCreateInvoice && invoiceMode ? 'Crear factura' : t('actions.create_quote') }}</h2>
                        <p class="mt-1 text-sm text-neutral-400">
                            {{ canCreateInvoice && invoiceMode ? 'Introduce los datos fiscales para generar la factura en PDF.' : t('quote_form.description') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md px-2 py-1 text-neutral-400 hover:bg-neutral-800 hover:text-white"
                        :aria-label="t('actions.close')"
                        @click="showQuoteModal = false"
                    >
                        ✕
                    </button>
                </div>

                <div class="mt-6 grid gap-4">
                    <fieldset v-if="!hasPromotions" class="grid gap-3 rounded-xl border border-amber-400/30 bg-amber-400/5 p-4">
                        <legend class="px-1 text-sm font-semibold text-amber-400">{{ adminDiscountCopy.title }}</legend>
                        <p class="text-xs text-neutral-400">{{ adminDiscountCopy.help }}</p>
                        <div v-for="p in discountProducts" :key="p.key" class="grid gap-3 rounded-lg border border-neutral-700 p-3">
                            <p class="text-sm font-semibold text-white">{{ p.title }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-2 text-sm text-neutral-300 sm:col-span-2">
                                    {{ adminDiscountCopy.code }}
                                    <input :value="productDiscounts[p.key]?.code ?? ''" type="text" maxlength="100" autocomplete="off" class="rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-white" :placeholder="adminDiscountCopy.codePlaceholder" @input="setProductDiscount(p.key, 'code', ($event.target as HTMLInputElement).value)" />
                                </label>
                                <label class="grid min-w-0 gap-2 text-sm text-neutral-300">
                                    {{ adminDiscountCopy.type }}
                                    <select :value="productDiscounts[p.key]?.kind ?? 'percentage'" class="w-full min-w-0 rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-white" @change="setProductDiscount(p.key, 'kind', ($event.target as HTMLSelectElement).value)">
                                        <option value="percentage">{{ adminDiscountCopy.percentage }}</option>
                                        <option value="fixed">{{ adminDiscountCopy.fixed }}</option>
                                    </select>
                                </label>
                                <label class="grid min-w-0 gap-2 text-sm text-neutral-300">
                                    {{ productDiscounts[p.key]?.kind === 'fixed' ? adminDiscountCopy.fixed + ' (€)' : adminDiscountCopy.percentage + ' (%)' }}
                                    <input :value="productDiscounts[p.key]?.value ?? ''" type="number" min="0" :max="productDiscounts[p.key]?.kind === 'fixed' ? 999999.99 : 100" step="0.01" class="w-full min-w-0 rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-white" placeholder="0" @input="setProductDiscount(p.key, 'value', ($event.target as HTMLInputElement).value)" />
                                </label>
                            </div>
                            <p v-if="selectedProductDiscounts.find((d) => d.key === p.key)" class="text-sm text-emerald-300">−{{ euroFormatter.format(selectedProductDiscounts.find((d) => d.key === p.key)!.amount) }}</p>
                            <button v-if="productDiscounts[p.key]" type="button" class="justify-self-start text-sm text-neutral-400 underline" @click="delete productDiscounts[p.key]">{{ funnelCopy.remove }}</button>
                        </div>
                    </fieldset>
                    <label class="grid gap-2 text-sm text-neutral-300">
                        {{ t('quote_form.client') }} *
                        <input
                            v-model="quoteClientName"
                            type="text"
                            class="rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white"
                            :placeholder="t('quote_form.client_placeholder')"
                        />
                    </label>
                    <label class="grid gap-2 text-sm text-neutral-300">
                        {{ t('quote_form.phone') }}
                        <input
                            v-model="quoteClientPhone"
                            type="tel"
                            class="rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white"
                            placeholder="+34..."
                        />
                    </label>
                    <label class="grid gap-2 text-sm text-neutral-300">
                        {{ t('quote_form.email') }}
                        <input
                            v-model="quoteClientEmail"
                            type="email"
                            class="rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white"
                            placeholder="cliente@email.com"
                        />
                    </label>
                    <label v-if="canCreateInvoice" class="flex items-center gap-2 text-sm text-neutral-200">
                        <input v-model="invoiceMode" type="checkbox" />
                        Crear factura
                    </label>
                    <fieldset v-if="canCreateInvoice && invoiceMode" class="grid gap-3 rounded-lg border border-neutral-700 p-3 sm:grid-cols-2">
                        <legend class="px-1 text-sm font-semibold text-amber-400">Datos fiscales</legend>
                        <label v-for="[key, label, required] in invoiceFields" :key="key" class="grid min-w-0 gap-1 text-sm text-neutral-300">
                            {{ label }}{{ required ? ' *' : '' }}
                            <input v-model="invoice[key]" :type="key === 'date' || key === 'operationDate' ? 'date' : 'text'"
                                :required="required" maxlength="150" class="form-input min-w-0" />
                        </label>
                        <label class="grid gap-1 text-sm text-neutral-300">
                            Destino del envío *
                            <select v-model="invoice.destination" class="form-input">
                                <option disabled value="">Selecciona un destino</option>
                                <option value="canarias">Canarias</option>
                                <option value="outside">Fuera de Canarias</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm text-neutral-300">
                            Coste de envío (€)
                            <input v-model.trim="invoice.shipping" type="text" inputmode="decimal" maxlength="9"
                                :placeholder="invoice.destination ? defaultInvoiceShipping.toFixed(2).replace('.', ',') : ''"
                                :aria-invalid="!validInvoiceShipping" class="form-input" />
                            <span v-if="!validInvoiceShipping" class="text-xs text-red-400">Introduce un importe positivo o cero, con hasta dos decimales.</span>
                        </label>
                        <label class="grid gap-1 text-sm text-neutral-300">
                            Impuesto *
                            <select :value="invoiceTax" :disabled="invoiceIgicExempt" class="form-input"
                                @change="invoice.tax = ($event.target as HTMLSelectElement).value">
                                <option disabled value="">Selecciona un impuesto</option>
                                <option value="IGIC">IGIC</option>
                                <option value="IVA">IVA</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm text-neutral-300">
                            Tipo incluido en el precio (%) *
                            <input :value="invoiceRateInput" :disabled="invoiceIgicExempt" type="number" min="0" max="100" step="0.01" class="form-input"
                                @input="invoice.rate = ($event.target as HTMLInputElement).value" />
                        </label>
                        <label class="grid gap-1 text-sm text-neutral-300 sm:col-span-2">
                            Mención fiscal{{ invoiceRateInput !== '' && invoiceRate === 0 ? ' *' : '' }}
                            <textarea v-model="invoice.taxNote" rows="2" maxlength="500" class="form-input"
                                placeholder="Régimen fiscal o motivo de la exención, si corresponde"></textarea>
                        </label>
                        <button v-if="!invoiceIgicExempt" type="button"
                            class="justify-self-start text-sm font-medium text-amber-400 underline sm:col-span-2"
                            @click="invoice.taxNote = igicExemptionNote">
                            Aplicar exención IGIC (0 %)
                        </button>
                        <p class="text-sm font-semibold text-white sm:col-span-2">Total factura {{ euroFormatter.format(invoiceTotalCents / 100) }}</p>
                    </fieldset>
                    <label v-if="!(canCreateInvoice && invoiceMode)" class="grid gap-2 text-sm text-neutral-300">
                        {{ t('quote_form.customs_taxes') }}
                        <textarea
                            v-model="quoteCustomsTaxes"
                            rows="4"
                            class="resize-y rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white"
                            :placeholder="t('quote_form.customs_taxes_placeholder')"
                        ></textarea>
                    </label>
                    <label v-if="customQuoteActive && !(canCreateInvoice && invoiceMode)" class="grid gap-2 text-sm text-neutral-300">
                        {{ t('quote_form.additional_include') }}
                        <textarea
                            v-model="quoteAdditionalInclude"
                            maxlength="1000"
                            rows="3"
                            class="resize-y rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-3 text-white"
                            :placeholder="t('quote_form.additional_include_placeholder')"
                        ></textarea>
                    </label>
                </div>
                <p v-if="quoteGenerationError" class="mt-4 text-sm text-red-400">
                    {{ quoteGenerationError }}
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        class="rounded-lg border border-neutral-700 px-4 py-2 text-sm text-neutral-300 hover:bg-neutral-900"
                        @click="showQuoteModal = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        v-if="canCreateInvoice && invoiceMode"
                        type="button"
                        :disabled="!invoiceReady || invoiceSaving"
                        class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-black disabled:opacity-40"
                        @click="generateQuote(false, true)"
                    >
                        {{ invoiceSaving ? 'Cargando…' : 'Vista previa de factura' }}
                    </button>
                    <button
                        v-else
                        type="button"
                        :disabled="!quoteClientName.trim()"
                        class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-black hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="generateQuote(false)"
                    >
                        {{ t('actions.generate_quote') }}
                    </button>
                </div>
            </section>
        </div>
    </div>
    <div v-if="showMissingVehicleForm" class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-2 sm:p-4" @click.self="showMissingVehicleForm = false">
        <div class="missing-vehicle-modal w-full max-w-[430px] overflow-y-auto rounded-xl border border-neutral-700 bg-neutral-900 p-4 shadow-2xl sm:max-h-[90vh] sm:max-w-xl sm:rounded-2xl sm:p-6">
            <div class="mb-2 flex items-start justify-between sm:mb-6"><div><h2 class="text-lg font-semibold text-amber-400 sm:text-2xl">{{ t('vehicle.form_title') }}</h2><p class="mt-1 hidden text-sm text-neutral-400 sm:block">{{ t('vehicle.form_description') }}</p></div><button type="button" class="leading-none text-2xl text-neutral-400" :aria-label="t('actions.cancel')" @click="showMissingVehicleForm = false">×</button></div>
            <div v-if="missingVehicleSent" class="rounded-lg border border-green-500/40 bg-green-500/10 p-4 text-green-300">{{ t('vehicle.form_success') }}</div>
            <form v-else novalidate class="grid gap-3 sm:gap-4" @submit.prevent="submitMissingVehicleForm">
                <div class="grid gap-3 sm:grid-cols-2 sm:gap-4"><input v-model="missingVehicleForm.first_name" required maxlength="100" :placeholder="t('vehicle.first_name')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.first_name }" @input="clearMissingVehicleFieldError('first_name')" /><input v-model="missingVehicleForm.last_name" required maxlength="100" :placeholder="t('vehicle.last_name')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.last_name }" @input="clearMissingVehicleFieldError('last_name')" /></div>
                <div class="grid gap-3 sm:gap-4"><input v-model="missingVehicleForm.email" required maxlength="255" type="email" :placeholder="t('vehicle.email')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.email }" @input="clearMissingVehicleFieldError('email')" /><input v-model="missingVehicleForm.phone" required maxlength="50" :placeholder="t('vehicle.phone')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.phone }" @input="clearMissingVehicleFieldError('phone')" /></div>
                <div class="grid gap-3 sm:grid-cols-2 sm:gap-4"><input v-model="missingVehicleForm.province" required maxlength="100" :placeholder="t('vehicle.province')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.province }" @input="clearMissingVehicleFieldError('province')" /><input v-model="missingVehicleForm.year" required type="number" min="1900" max="2100" :placeholder="t('vehicle.year')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.year }" @input="clearMissingVehicleFieldError('year')" /></div>
                <div class="grid gap-3 sm:grid-cols-2 sm:gap-4"><input v-model="missingVehicleForm.brand" required maxlength="100" :placeholder="t('fields.brand')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.brand }" @input="clearMissingVehicleFieldError('brand')" /><input v-model="missingVehicleForm.model" required maxlength="255" :placeholder="t('fields.model')" class="form-input" :class="{ 'form-input-error': missingVehicleFieldErrors.model }" @input="clearMissingVehicleFieldError('model')" /></div>
                <textarea v-model="missingVehicleForm.comment" maxlength="5000" rows="2" :placeholder="t('vehicle.comment')" class="form-input missing-vehicle-comment" :class="{ 'form-input-error': missingVehicleFieldErrors.comment }" @input="clearMissingVehicleFieldError('comment')"></textarea>
                <p v-if="missingVehicleError" class="text-xs text-red-400 sm:text-sm">{{ missingVehicleError }}</p>
                <div class="grid gap-3 sm:gap-4"><label class="upload-photo-button" :class="{ 'upload-photo-selected': missingVehicleForm.photo, 'form-input-error': missingVehicleFieldErrors.photo }"><span class="truncate">{{ missingVehicleForm.photo ? missingVehicleForm.photo.name : t('vehicle.upload_photo') }}</span><input type="file" accept="image/*" @change="selectMissingVehiclePhoto" /></label><button type="submit" :disabled="missingVehicleSending" class="rounded-lg bg-amber-400 px-4 py-3 font-semibold text-black">{{ missingVehicleSending ? t('vehicle.form_sending') : t('vehicle.form_submit') }}</button></div>
            </form>
        </div>
    </div>
</template>

<style>
.quote-print-document { display: none; }
@media print {
    @page quote-document { size: A4; margin: 12mm; }
    body:has(> .quote-print-document) { margin: 0 !important; background: white !important; }
    body:has(> .quote-print-document) > :not(.quote-print-document) { display: none !important; }
    body > .quote-print-document { display: block; page: quote-document; }
    body > .invoice-draft-print { display: none; }
}
</style>

<style scoped>
.mode-paths{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}
.mode-path{position:relative;min-height:260px;overflow:hidden;border:1px solid #383838;border-radius:16px;background:#101010;color:#fff;text-align:left;transition:transform .2s,border-color .2s;isolation:isolate}
.mode-path:hover{transform:translateY(-4px);border-color:#D8AE2D}
.mode-path:focus-visible{outline:2px solid #D8AE2D;outline-offset:5px}
.mode-path img{position:absolute;inset:0;z-index:-2;width:100%;height:100%;object-fit:cover;object-position:50% 35%}
.mode-path-shade{position:absolute;inset:0;background:linear-gradient(0deg,#101010 5%,#101010b0 35%,transparent 75%);z-index:-1}
.mode-path-content{position:absolute;inset:auto 22px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.mode-path-title{display:block;font-size:25px;font-weight:700;line-height:1.15}
.mode-path-description{display:block;font-size:17px;margin-top:5px;color:#d0d0d0}
.mode-path-arrow{font-size:32px;line-height:1;flex-shrink:0}
@media(max-width:767px){.mode-paths{gap:10px}.mode-path{min-height:185px;border-radius:12px}.mode-path-content{inset:auto 12px 14px;gap:3px}.mode-path-title{font-size:17px}.mode-path-description{font-size:12px;line-height:1.4}.mode-path-arrow{font-size:25px}}
@media(prefers-reduced-motion:reduce){.mode-path{transition:none}.mode-path:hover{transform:none}}

.step-context-label {
    position: absolute;
    left: 50%;
    top: 0;
    z-index: 2;
    max-width: calc(100% - 5rem);
    transform: translate(-50%, -50%);
    overflow: hidden;
    border: 1px solid currentColor;
    border-radius: 9999px;
    background: #121212;
    padding: 0.1rem 0.65rem;
    color: #d8ae2d;
    font-size: 0.625rem;
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: 0.08em;
    text-overflow: ellipsis;
    text-transform: uppercase;
    white-space: nowrap;
}

.quote-scrollbar {
    scrollbar-color: #525252 #171717;
    scrollbar-width: thin;
}
.summary-product-link { display: inline-flex; align-items: flex-start; gap: 0.35rem; text-align: left; font-weight: 500; color: #f5f5f5; text-decoration-line: underline; text-decoration-color: rgba(216, 174, 45, 0.7); text-decoration-thickness: 1px; text-underline-offset: 4px; transition: color 150ms ease, text-decoration-color 150ms ease; }
.summary-product-link:hover, .summary-product-link:focus-visible, .summary-product-link:active { color: #d8ae2d; text-decoration-color: #d8ae2d; }
.product-title-three-lines { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; }
.product-details-carousel { display: flex; width: 100%; overflow-x: auto; overscroll-behavior-x: contain; scroll-snap-type: x mandatory; scrollbar-width: none; border: 1px solid #262626; border-radius: 0.75rem; background: #000; }
.product-details-carousel::-webkit-scrollbar { display: none; }
.product-details-slide { display: flex; min-width: 100%; height: clamp(16rem, 70vw, 32rem); align-items: center; justify-content: center; scroll-snap-align: start; scroll-snap-stop: always; }
.product-details-slide img { width: 100%; height: 100%; padding: 0.75rem; object-fit: contain; object-position: center; }
.body-html :deep(img) { cursor: zoom-in; }
.product-carousel-arrow { position: absolute; top: 50%; display: grid; width: 2.75rem; height: 2.75rem; transform: translateY(-50%); place-items: center; border: 1px solid #fbbf24; border-radius: 9999px; background: rgba(18, 18, 18, 0.9); color: #fbbf24; font-size: 2rem; line-height: 1; transition: transform 100ms ease, background-color 150ms ease; }
.product-carousel-arrow:hover { background: #292524; }
.product-carousel-arrow:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
.product-carousel-arrow:active { transform: translateY(-50%) scale(0.95); }
.product-carousel-arrow:disabled { cursor: default; opacity: 0.3; }
.body-html { min-width: 0; overflow-wrap: anywhere; color: #e5e5e5; line-height: 1.7; }
.body-html :deep(img), .body-html :deep(table), .body-html :deep(video), .body-html :deep(iframe) { max-width: 100%; height: auto; }
.body-html :deep(table) { display: block; overflow-x: auto; border-collapse: collapse; }
.body-html :deep(th), .body-html :deep(td) { border: 1px solid #404040; padding: 0.5rem; text-align: left; }
.body-html :deep(p), .body-html :deep(ul), .body-html :deep(ol), .body-html :deep(table) { margin-block: 0.75rem; }
.body-html :deep(ul), .body-html :deep(ol) { padding-left: 1.25rem; }
.body-html :deep(a) { color: #fbbf24; text-decoration: underline; text-underline-offset: 2px; }
.summary-remove-button { display: inline-flex; height: 1.5rem; width: 1.5rem; flex: none; align-items: center; justify-content: center; border: 1px solid rgba(216, 174, 45, 0.42); border-radius: 0.375rem; background: rgba(216, 174, 45, 0.08); color: rgba(216, 174, 45, 0.78); transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease; }
.summary-remove-button svg { height: 0.85rem; width: 0.85rem; }
.summary-remove-button:hover, .summary-remove-button:focus-visible, .summary-remove-button:active { border-color: #d8ae2d; background: rgba(216, 174, 45, 0.18); color: #d8ae2d; }
.form-input { width: 100%; border: 1px solid #404040; border-radius: 0.5rem; background: #121212; padding: 0.75rem 1rem; color: white; }
.form-input::placeholder { color: #737373; }
.form-input-error { border-color: #ef4444; box-shadow: 0 0 0 1px #ef4444; }
.form-input-error::placeholder { color: #f87171; }
.upload-photo-button { position: relative; display: flex; min-height: 3.5rem; cursor: pointer; align-items: center; justify-content: center; border: 1px dashed #737373; border-radius: 0.5rem; padding: 0.75rem 1rem; color: #d4d4d4; text-align: center; }
.upload-photo-button:hover, .upload-photo-selected { border-color: #fbbf24; background: rgba(251, 191, 36, 0.12); color: #fbbf24; }
.upload-photo-button input { position: absolute; inset: 0; height: 100%; width: 100%; cursor: pointer; opacity: 0; }
.missing-vehicle-option { background: #fbbf24; color: #000; font-weight: 700; }

@media (max-width: 639px) {
    .missing-vehicle-modal {
        height: calc(100dvh - 1rem);
        max-height: calc(100dvh - 1rem);
        overscroll-behavior: contain;
    }

    .missing-vehicle-modal .form-input {
        min-width: 0;
        padding: 0.625rem 0.75rem;
        font-size: 0.875rem;
        line-height: 1.25rem;
    }

    .missing-vehicle-modal .missing-vehicle-comment {
        min-height: 3.25rem;
        resize: none;
    }

    .missing-vehicle-modal .upload-photo-button {
        min-width: 0;
        min-height: 2.5rem;
        padding: 0.5rem 0.65rem;
        font-size: 0.75rem;
    }

    .mobile-model-section {
        width: 16rem;
        max-width: 100%;
        margin: 1.5rem auto 0;
    }

    .mobile-model-buttons {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }

    .mobile-model-buttons > button {
        width: 100%;
        min-width: 0;
        padding-inline: 0.5rem;
        text-align: center;
    }

    .mobile-model-buttons > .mobile-missing-model-button {
        grid-column: 1 / -1;
    }

    .mobile-vehicle-select {
        display: block;
        width: 16rem;
        max-width: 100%;
        margin-inline: auto;
        appearance: none;
        background-repeat: no-repeat;
        background-position: right 0.85rem center;
        padding-right: 2.5rem;
    }

    .mobile-vehicle-select.vehicle-select-pending {
        border: 2px solid rgba(239, 68, 68, 0.6);
        background-color: rgba(239, 68, 68, 0.1);
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23FCA5A5' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
        color: #fca5a5;
    }

    .mobile-vehicle-select.vehicle-select-complete {
        border: 2px solid rgba(52, 211, 153, 0.6);
        background-color: rgba(52, 211, 153, 0.1);
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2334D399' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
        color: #34d399;
    }

    .mobile-vehicle-select.vehicle-select-pending:focus {
        outline: 2px solid rgba(239, 68, 68, 0.3);
        outline-offset: 2px;
    }

    .mobile-vehicle-select.vehicle-select-complete:focus {
        outline: 2px solid rgba(52, 211, 153, 0.3);
        outline-offset: 2px;
    }

    .vehicle-option-select {
        font-size: 16px;
        line-height: 1.5;
    }

    .vehicle-option-select option {
        min-height: 3rem;
        padding: 0.75rem;
        font-size: 32px;
        line-height: 1.5;
    }
}

.quote-scrollbar::-webkit-scrollbar {
    width: 8px;
}

.quote-scrollbar::-webkit-scrollbar-track {
    border-radius: 9999px;
    background: #171717;
}

.quote-scrollbar::-webkit-scrollbar-thumb {
    border: 2px solid #171717;
    border-radius: 9999px;
    background: #525252;
}

.quote-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #737373;
}

.quote-summary-scrollbar {
    scrollbar-color: #d8ae2d #211d10;
    scrollbar-width: auto;
}

.quote-summary-scrollbar::-webkit-scrollbar {
    width: 14px;
}

.quote-summary-scrollbar::-webkit-scrollbar-track {
    border: 1px solid rgba(216, 174, 45, 0.28);
    border-radius: 9999px;
    background: #211d10;
}

.quote-summary-scrollbar::-webkit-scrollbar-thumb {
    border: 2px solid #211d10;
    border-block-width: 10px;
    border-radius: 9999px;
    background: #d8ae2d;
    background-clip: padding-box;
}

.quote-summary-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #f0c438;
    background-clip: padding-box;
}
</style>
