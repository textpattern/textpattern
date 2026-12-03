import js from "@eslint/js";
import globals from "globals";
import { defineConfig } from "eslint/config";

export default defineConfig([
    {
        files: [
            "**/*.{js,mjs,cjs}"
        ],
        plugins: {js},
        extends: [
            "js/recommended"
        ],
        languageOptions: {
            globals: globals.browser
        },
        rules: {
            "no-cond-assign": 0,
            "no-console": 0,
            "no-extra-boolean-cast": 1,
            "no-redeclare": 1,
            "no-undef": 0,
            "no-unused-vars": 0,
            "no-useless-escape": 0,
            "quotes": [
                2,
                "single"
            ]
        },
    },
]);
