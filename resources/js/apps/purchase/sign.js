import { createApp, h, ref } from 'vue'
import PostalCodeInput from '../../shared/components/PostalCodeInput.vue'

/**
 * Aankoopborderel (Blade): vervangt het gewone postcodeveld door het veld dat de gemeente invult.
 * Laadt dit script niet, dan blijft het gewone veld gewoon werken.
 */
const form = document.getElementById('form')
const plain = form?.elements.postal_code
const cityInput = form?.elements.city
const countryInput = form?.elements.country

if (plain && cityInput) {
    const postalCode = ref(plain.value)
    const city = ref(cityInput.value)
    const country = ref(countryInput?.value ?? '')

    cityInput.addEventListener('input', () => { city.value = cityInput.value })
    countryInput?.addEventListener('input', () => { country.value = countryInput.value })

    const holder = document.createElement('span')
    holder.style.display = 'contents'
    plain.replaceWith(holder)

    createApp({
        render: () => h(PostalCodeInput, {
            name: 'postal_code',
            inputmode: 'numeric',
            autocomplete: 'postal-code',
            required: true,
            theme: 'light',
            country: country.value,
            modelValue: postalCode.value,
            'onUpdate:modelValue': value => { postalCode.value = value },
            city: city.value,
            'onUpdate:city': value => {
                city.value = value
                cityInput.value = value
            },
        }),
    }).mount(holder)
}
