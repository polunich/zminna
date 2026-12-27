// the messages of commits: Conventional Commits,
// a title of at most 71 characters with a blank line after it,
// and ASCII text
export default {
  extends: ["@commitlint/config-conventional"],
  plugins: [
    {
      rules: {
        "message-ascii": ({ header, body, footer }) => [
          [header, body, footer].every((part) => !/[^\t\n\x20-\x7e]/.test(part ?? "")),
          "the message holds a character outside ASCII",
        ],
      },
    },
  ],
  rules: {
    "body-leading-blank": [2, "always"],
    "header-max-length": [2, "always", 71],
    "message-ascii": [2, "always"],
  },
};
