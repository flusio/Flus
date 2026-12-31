// Return a comparable version of the value, so searching for "eco" matches
// an item titled "Écologie".
//
// The NFD normalization splits the accented characters into a base letter
// followed by a combining mark ("é" becomes "e" + U+0301). The Diacritic
// Unicode property matches these marks, which are then removed.
//
// The characters that have no canonical decomposition are left alone, so
// "ø" or "ß" still have to be typed as is.
export default function (value) {
    return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').trim().toLowerCase();
};
