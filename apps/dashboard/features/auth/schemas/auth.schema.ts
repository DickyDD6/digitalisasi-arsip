import z from "zod";

const login = z.object({
  email: z.email("Email Tidak Valid"),
  password: z.string(),
});

const ssoLogin = z.object({
  username: z.string().min(1, "Username atau email kampus wajib diisi"),
  password: z.string().min(1, "Kata sandi kampus wajib diisi"),
});

export const AUTH_SCHEMA = { login, ssoLogin };
