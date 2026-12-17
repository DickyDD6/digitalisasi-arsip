import type { NextConfig } from "next";

const apiOrigin = (() => {
  try {
    return process.env.NEXT_PUBLIC_API_URL
      ? new URL(process.env.NEXT_PUBLIC_API_URL).origin
      : "";
  } catch {
    return "";
  }
})();

const isDev = process.env.NODE_ENV !== "production";
const localApiOrigins = ["http://localhost:8000", "http://127.0.0.1:8000"];
const productionApiOrigins = ["https://arsip.dickydwidermawan.me"];

const connectSrc = [
  "'self'",
  // Fall back to the default local API origin when NEXT_PUBLIC_API_URL is unset.
  ...(isDev || !apiOrigin ? localApiOrigins : []),
  ...(isDev ? ["ws://localhost:3000", "ws://127.0.0.1:3000"] : []),
  ...productionApiOrigins,
  apiOrigin,
]
  .filter(Boolean)
  .join(" ");

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  {
    key: "Permissions-Policy",
    value: "camera=(), microphone=(), geolocation=()",
  },
  {
    key: "Content-Security-Policy",
    value: [
      "default-src 'self'",
      `script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""} blob:`,
      "style-src 'self' 'unsafe-inline'",
      "img-src 'self' data: blob:",
      "font-src 'self' data:",
      `connect-src ${connectSrc}`,
      "worker-src 'self' blob:",
      "frame-src 'self' blob:",
      "object-src 'none'",
      "base-uri 'self'",
      "form-action 'self'",
      "frame-ancestors 'none'",
    ].join("; "),
  },
];

const nextConfig: NextConfig = {
  experimental: {
    authInterrupts: true,
  },
  transpilePackages: ["@repo/ui"],
  async headers() {
    return [
      {
        source: "/(.*)",
        headers: securityHeaders,
      },
    ];
  },
};

export default nextConfig;
