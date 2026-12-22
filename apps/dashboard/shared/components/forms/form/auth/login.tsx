import { AUTH_SCHEMA } from "@/features/auth/schemas/auth.schema";
import { Building2, KeyRound, UserRound } from "lucide-react";
import { formOptions } from "@tanstack/react-form-nextjs";
import { withForm } from "../../form-context";

export const loginFormOptions = formOptions({
  defaultValues: {
    email: "",
    password: "",
  },
  validators: {
    onDynamic: AUTH_SCHEMA.login,
  },
});

export const LoginForm = withForm({
  ...loginFormOptions,
  render: ({ form }) => (
    <>
      <form.AppField name="email">
        {(field) => (
          <field.TextField
            label="Email"
            placeholder="Masukkan Email"
            icon={{ side: "left", element: <UserRound /> }}
          />
        )}
      </form.AppField>
      <form.AppField name="password">
        {(field) => (
          <field.Password
            label="Kata Sandi"
            placeholder="Masukkan Kata Sandi"
            icon={{ side: "left", element: <KeyRound /> }}
          />
        )}
      </form.AppField>
    </>
  ),
});

export const ssoLoginFormOptions = formOptions({
  defaultValues: {
    username: "",
    password: "",
  },
  validators: {
    onDynamic: AUTH_SCHEMA.ssoLogin,
  },
});

export const SsoLoginForm = withForm({
  ...ssoLoginFormOptions,
  render: ({ form }) => (
    <>
      <form.AppField name="username">
        {(field) => (
          <field.TextField
            label="Username / Email Kampus"
            placeholder="Masukkan username atau email kampus"
            icon={{ side: "left", element: <Building2 /> }}
          />
        )}
      </form.AppField>
      <form.AppField name="password">
        {(field) => (
          <field.Password
            label="Kata Sandi Kampus"
            placeholder="Masukkan kata sandi kampus"
            icon={{ side: "left", element: <KeyRound /> }}
          />
        )}
      </form.AppField>
    </>
  ),
});
