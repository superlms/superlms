<?php

namespace App\Http\Controllers\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AboutApp;
use App\Models\Admin\RulesAndRegulation;
use App\Models\Admin\SchoolInfo;
use App\Models\Admin\TermAndCondition;
use App\Models\PrivacyPolicy;
use App\Models\Student\Chapter;
use App\Models\Student\Section;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use App\Models\Student\Subject;
use App\Models\Student\Topic;
use App\Models\TermOfUse;
use App\Models\User;
use App\Services\OtplessService;
use App\Services\OtpMailService;
use App\Services\ResponseService;
use App\Support\AdminAppOtp;
use App\Support\AppResetOtp;
use App\Support\LoginIdentifier;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    protected $responseService;

    public function unauthenticate()
    {
        $responseArray = [
            'status' => false,
            'message' => 'Your are not logged in',
            'status_code' => 403,
        ];
        return response()->json($responseArray, 403);
    }

    public function __construct(ResponseService $responseService)
    {
        $this->responseService = $responseService;
    }

    /**
     * POST /api/v1/login
     *
     * Unified login for every user type. The app shows a single login screen:
     * a student enters their admission number, a teacher their username, and
     * an admin, sub-admin or accounts user their email. The role is worked out
     * from the identifier (App\Support\LoginIdentifier) — there is no "select
     * user type" step. A teacher's email still works while it belongs to one
     * teacher alone.
     *
     * Body:
     *   - identifier (required) — admission number, username OR email
     *   - password   (required)
     *
     * Back-compat: also accepts `admission_number` or `email` in place of `identifier`.
     *
     * Returns: { user, token, token_type, role, user_type, dashboard }
     *   where user_type / dashboard ∈ { student, teacher, admin, accounts }.
     *
     * A school admin or sub-admin gets no session here, as on the web: the app
     * sends `otp_supported`, a code is mailed, and the reply is
     * { otp_required, user_id, email, otp_token, expires_in, resend_in } for
     * POST /login/verify-otp. Without `otp_supported` (an older app) an admin
     * is asked to update the app.
     */
    public function login(Request $request)
    {
        $identifier = trim((string) $request->input('identifier', ''));
        if ($identifier === '') {
            // Accept the legacy single-purpose fields too.
            $identifier = trim((string) ($request->input('email') ?? $request->input('admission_number') ?? ''));
        }

        $validator = Validator::make(
            ['identifier' => $identifier, 'password' => $request->input('password')],
            ['identifier' => 'required|string', 'password' => 'required|string'],
        );

        if ($validator->fails()) {
            return $this->responseService->error(
                implode(' ', $validator->errors()->all()),
                422
            );
        }

        try {
            // A teacher signs in with their username, not their email.
            [$user, $why] = LoginIdentifier::resolve($identifier, teacherEmail: false);

            if (!$user) {
                return $this->responseService->error($why, 401);
            }

            if (!Hash::check($request->password, $user->password)) {
                return $this->responseService->error('The provided password is incorrect.', 401);
            }

            // Owner admins stay usable even if flagged inactive (mirrors AdminController);
            // every other role must be active.
            if (!$user->is_active && $user->role !== 'admin') {
                return $this->responseService->error('Your account has been deactivated. Please contact support.', 403);
            }

            // Staff roles must belong to an organization.
            if (in_array($user->role, ['admin', 'sub-admin', 'accounts'], true) && !$user->organization_id) {
                return $this->responseService->error('No organization assigned to this account.', 403);
            }

            if (AdminAppOtp::required($user)) {
                if (!$request->boolean('otp_supported')) {
                    return $this->responseService->error(AdminAppOtp::UPDATE_APP_MESSAGE, 426);
                }

                try {
                    return $this->responseService->success(
                        AdminAppOtp::challenge($user, 'login'),
                        'We sent a code to your email address.'
                    );
                } catch (\RuntimeException $e) {
                    return $this->otpSendFailed($user, $e);
                }
            }

            return $this->loginSuccess($user);
        } catch (\Exception $e) {
            return $this->responseService->error('Login failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /api/v1/login/verify-otp
     *
     * A school admin's sign-in, finished: the code mailed by POST /login for
     * that request. Body: user_id, otp_token, otp. Returns what /login returns
     * for everyone else.
     */
    public function verifyLoginOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'   => 'required|integer',
            'otp_token' => 'required|string|max:100',
            'otp'       => 'required|digits:6',
        ]);

        if ($validator->fails()) {
            return $this->responseService->error(implode(' ', $validator->errors()->all()), 422);
        }

        $user = User::whereIn('role', ['admin', 'sub-admin'])->find($request->user_id);
        if (!$user) {
            return $this->responseService->error(AdminAppOtp::EXPIRED_MESSAGE, 401);
        }

        try {
            AdminAppOtp::verify($user, 'login', (string) $request->otp_token, (string) $request->otp);
        } catch (\Exception $e) {
            return $this->responseService->error($e->getMessage(), 401);
        }

        // Whatever changed while the code was on its way still counts.
        if ($refusal = AdminAppOtp::refusal($user)) {
            return $this->responseService->error($refusal, 403);
        }

        return $this->loginSuccess($user);
    }

    /**
     * POST /api/v1/login/resend-otp
     *
     * A new code for a school admin's pending sign-in — at the login screen
     * (purpose "login", the default) or in the account switcher ("switch").
     * Body: user_id, otp_token, purpose.
     */
    public function resendLoginOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'   => 'required|integer',
            'otp_token' => 'required|string|max:100',
            'purpose'   => 'nullable|in:login,switch',
        ]);

        if ($validator->fails()) {
            return $this->responseService->error(implode(' ', $validator->errors()->all()), 422);
        }

        $user = User::whereIn('role', ['admin', 'sub-admin'])->find($request->user_id);
        if (!$user) {
            return $this->responseService->error(AdminAppOtp::EXPIRED_MESSAGE, 401);
        }

        try {
            $wait = AdminAppOtp::resend($user, (string) $request->input('purpose', 'login'), (string) $request->otp_token);
        } catch (\InvalidArgumentException $e) {
            return $this->responseService->error($e->getMessage(), 401);
        } catch (\RuntimeException $e) {
            return $this->otpSendFailed($user, $e);
        }

        if ($wait) {
            return $this->responseService->error("Please wait {$wait} seconds before requesting a new OTP.", 429);
        }

        return $this->responseService->success([
            'otp_token'  => (string) $request->otp_token,
            'expires_in' => OtpMailService::CODE_TTL_SECONDS,
            'resend_in'  => OtpMailService::RESEND_COOLDOWN_SECONDS,
        ], 'OTP resent successfully to your email address.');
    }

    /** A code that could not go out: locked out, expired, or no mail channel worked. */
    private function otpSendFailed(User $user, \RuntimeException $e)
    {
        return $this->responseService->error(
            $e->getMessage(),
            OtpMailService::lockedUntil($user) ? 429 : 503
        );
    }

    /** A session for the app, and who it belongs to. */
    private function loginSuccess(User $user)
    {
        $userType = $this->userTypeForRole($user->role);
        $token    = $user->createToken('auth_token')->plainTextToken;
        $parts    = explode('|', $token);

        return $this->responseService->success([
            'user'       => $this->loginProfile($user, $userType),
            'token'      => end($parts),
            'token_type' => 'Bearer',
            'role'       => $user->role,
            'user_type'  => $userType,
            'dashboard'  => $userType,
        ], 'Login successful');
    }

    /** Map a DB role to the app's friendly account type. */
    private function userTypeForRole(string $role): string
    {
        return match ($role) {
            'teacher'            => 'teacher',
            'admin', 'sub-admin' => 'admin',
            'accounts'           => 'accounts',
            default              => 'student',
        };
    }

    /** Normalised profile returned by the unified login for any role. */
    private function loginProfile(User $user, string $userType): array
    {
        $org = $user->organization;

        $profile = [
            'id'           => $user->id,
            'name'         => $user->name,
            'email'        => $user->email,
            'role'         => $user->role,
            'user_type'    => $userType,
            'image'        => $user->image,
            'organization' => $org ? [
                'id'          => $org->id,
                'name'        => $org->name,
                'logo'        => $org->logo,
                'school_code' => $org->school_code ?? null,
            ] : null,
        ];

        // A teacher signs in with their username, so they are told it.
        if ($userType === 'teacher') {
            $profile['username'] = $user->username;
        }

        // School admins / sub-admins carry the functionalities they may access,
        // so the mobile app can show only the assigned screens (web parity).
        if ($userType === 'admin') {
            $profile['permissions'] = $user->apiPermissions();
        }

        if ($userType === 'student') {
            $student = StudentDetail::with(['standard:id,name,code', 'section:id,name'])
                ->where('user_id', $user->id)
                ->first();

            if ($student) {
                $profile['admission_number'] = $student->admission_no;
                $profile['roll_no']          = $student->roll_no;
                $profile['class']            = trim(
                    ($student->standard->name ?? '') .
                    ($student->section ? ' - ' . $student->section->name : '')
                ) ?: null;
                $profile['name']             = $student->full_name ?? $user->name;
                $profile['image']            = $student->image ?? $user->image;
            }
        }

        return $profile;
    }

    /**
     * POST /api/v1/forgot-password
     *
     * The code that starts a password reset, mailed to the address the school
     * has for that account and sent on WhatsApp to its registered mobile
     * (App\Support\AppResetOtp — student, teacher and admin alike). Identified
     * as at login: a student's admission number, a teacher's username, a staff
     * email (`identifier`; the older `email` field still works). The reply says
     * where it went (`email`, `mobile`, each half hidden or null), so the app
     * can show it without the account ever giving it away in full.
     */
    public function forgotPassword(Request $request)
    {
        $identifier = trim((string) ($request->input('identifier') ?? $request->input('email') ?? ''));

        $validator = Validator::make(['identifier' => $identifier], [
            'identifier' => 'required|string|max:191',
        ]);

        if ($validator->fails()) {
            return $this->responseService->errorResponse(
                implode(', ', $validator->errors()->all()),
                400
            );
        }

        [$user, $why] = LoginIdentifier::resolve($identifier);

        if (!$user) {
            return $this->responseService->errorResponse($why, 404);
        }

        // The code goes by email and on WhatsApp to the registered mobile
        // (App\Support\AppResetOtp); either one is enough.
        $whatsAppTo = AppResetOtp::whatsAppTo($user);

        if (!$user->email && !$whatsAppTo) {
            return $this->responseService->errorResponse(
                'This account has no email address or mobile number on record. Please ask the school to add one.',
                422
            );
        }

        try {
            $otpToken = OtpMailService::sendOtp($user, AppResetOtp::panel($user), null, $whatsAppTo, $delivery);
            $sentTo   = AppResetOtp::sentTo($delivery);

            return $this->responseService->success(
                [
                    'user_id'    => $user->id,
                    // Said as ra****ta@gmail.com / +91 ••••••5914 — an admission
                    // number alone must not hand out somebody's address. Only
                    // where the code really went.
                    'email'      => $sentTo['email'],
                    'mobile'     => $sentTo['mobile'],
                    'expires_in' => 120, // seconds
                    // Send back with verify-otp / resend-otp / change-password:
                    // this request's code is the only one they accept.
                    'otp_token'  => $otpToken,
                ],
                AppResetOtp::sentMessage($sentTo)
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'Failed to send OTP: ' . $e->getMessage(),
                500
            );
        }
    }

    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'   => 'required|numeric',
            'otp'       => 'required|digits:6',
            'otp_token' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return $this->responseService->errorResponse(
                implode(', ', $validator->errors()->all()),
                400
            );
        }

        $user = User::find($request->user_id);

        if (!$user) {
            return $this->responseService->errorResponse('User not found.', 404);
        }

        try {
            // The app verifies here for both password resets and the admin
            // sign-in, so the request is kept for change-password either way.
            OtpMailService::verifyOtp($user, (string) $request->otp, $this->otpToken($request, $user), forReset: true);
        } catch (Exception $e) {
            return $this->responseService->errorResponse($e->getMessage(), 401);
        }

        return $this->responseService->success(
            ['user_id' => $user->id],
            'OTP verified successfully.'
        );
    }

    public function resendOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'   => 'required|numeric',
            'otp_token' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return $this->responseService->errorResponse(
                implode(', ', $validator->errors()->all()),
                400
            );
        }

        $user = User::find($request->user_id);

        if (!$user) {
            return $this->responseService->errorResponse('User not found.', 404);
        }

        $otpToken  = $this->otpToken($request, $user);
        $remaining = OtpMailService::resendAvailableIn($user, $otpToken);
        if ($remaining > 0) {
            return $this->responseService->errorResponse(
                "Please wait {$remaining} seconds before requesting a new OTP.",
                429
            );
        }

        try {
            $otpToken = OtpMailService::sendOtp($user, AppResetOtp::panel($user), $otpToken, AppResetOtp::whatsAppTo($user), $delivery);
            $sentTo   = AppResetOtp::sentTo($delivery);

            return $this->responseService->success(
                [
                    'user_id'    => $user->id,
                    'email'      => $sentTo['email'],
                    'mobile'     => $sentTo['mobile'],
                    'expires_in' => 120,
                    'otp_token'  => $otpToken,
                ],
                AppResetOtp::sentMessage($sentTo, resent: true)
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'Failed to resend OTP: ' . $e->getMessage(),
                500
            );
        }
    }

    /**
     * The OTP request a call belongs to. App builds from before otp_token don't
     * send one; for them the user's latest request stands in.
     */
    private function otpToken(Request $request, User $user): ?string
    {
        return $request->filled('otp_token')
            ? (string) $request->input('otp_token')
            : OtpMailService::latestChallenge($user);
    }

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string', 'min:8', 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[@$!%*#?&]/', 'confirmed'],
            'user_id' => 'required|numeric',
            'otp_token' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return $this->responseService->errorResponse(
                implode(', ', $validator->errors()->all()),
                400
            );
        }

        try {
            $user = User::find($request->user_id);
            if (!$user) {
                return $this->responseService->errorResponse(
                    'User not found',
                    404
                );
            }

            // Only a verified OTP request of this user's lets the password
            // change, and only once.
            if (!OtpMailService::consumeVerified($user, $this->otpToken($request, $user))) {
                return $this->responseService->errorResponse(
                    'OTP not verified',
                    400
                );
            }

            $user->password = Hash::make($request->password);
            $user->rememberPlainPassword($request->password);
            $user->save();

            $token = $user->createToken('authToken')->plainTextToken;
            $token = explode('|', $token)[1];

            return $this->responseService->authResponse(
                new UserResource($user),
                $token,
                'Password updated successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function updatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => [
                'required',
                'string',
                'min:8',
                'regex:/[a-z]/',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'regex:/[@$!%*#?&]/',
                'confirmed'
            ]
        ], [
            'current_password.required' => 'Current password is required.',
            'new_password.required' => 'New password is required.',
            'new_password.min' => 'New password must be at least 8 characters.',
            'new_password.regex' => 'New password must contain at least one lowercase letter, one uppercase letter, one number, and one special character.',
            'new_password.confirmed' => 'New password confirmation does not match.',
        ]);

        if ($validator->fails()) {
            return $this->responseService->errorResponse(
                implode(', ', $validator->errors()->all()),
                400
            );
        }

        try {
            // Get authenticated user using Auth facade
            $user = Auth::user();

            if (!$user) {
                return $this->responseService->errorResponse(
                    'Authentication required',
                    401
                );
            }

            // Verify current password
            if (!Hash::check($request->current_password, $user->password)) {
                return $this->responseService->errorResponse(
                    'Current password is incorrect',
                    401
                );
            }

            // Check if new password is same as current
            if (strcmp($request->current_password, $request->new_password) === 0) {
                return $this->responseService->errorResponse(
                    'New password must be different from current password',
                    400
                );
            }

            // Update password
            $user->password = Hash::make($request->new_password);
            $user->rememberPlainPassword($request->new_password);
            $user->save();

            // Revoke all tokens and create new one
            $user->tokens()->delete();
            $token = $user->createToken('authToken')->plainTextToken;
            $token = explode('|', $token)[1];

            return $this->responseService->authResponse(
                new UserResource($user),
                $token,
                'Password updated successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function schoolInfo()
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return $this->responseService->errorResponse(
                    'Authentication required',
                    401
                );
            }

            $schoolInfo = SchoolInfo::with(['managementTeam', 'documents', 'organization'])
                ->where('organization_id', $user->organization_id)
                ->first();

            if (!$schoolInfo) {
                return $this->responseService->errorResponse(
                    'School information not found',
                    404
                );
            }

            $schoolData = $schoolInfo->toArray();

            // Add full URLs for management team photos
            $schoolData['management_team'] = $schoolInfo->managementTeam->map(function ($member) {
                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'designation' => $member->designation,
                    'photo_url' => $member->photo_path,
                    'sort_order' => $member->sort_order
                ];
            });

            // Add full URLs for documents
            $schoolData['documents'] = $schoolInfo->documents->map(function ($document) {
                return [
                    'id' => $document->id,
                    'title' => $document->title,
                    'file_url' => $document->file_path,
                    'file_type' => $document->file_type,
                    'sort_order' => $document->sort_order
                ];
            });

            $schoolData['organization'] = [
                'logo_url' => $schoolInfo->organization->logo,
                'name' => $schoolInfo->organization->name
            ];

            return $this->responseService->success(
                $schoolData,
                'School information retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function aboutApp()
    {
        try {
            $aboutInfo = AboutApp::first();
            if (!$aboutInfo) {
                return $this->responseService->errorResponse(
                    'App information not found',
                    404
                );
            }

            $data = $aboutInfo->toArray();

            // Normalise core team: expose a consistent photo_url + url for each member.
            $data['core_team'] = collect($aboutInfo->core_team ?? [])
                ->map(function ($m, $i) {
                    return [
                        'id'          => $m['id'] ?? $i + 1,
                        'name'        => $m['name'] ?? '',
                        'designation' => $m['designation'] ?? '',
                        'photo_url'   => $m['photo_url'] ?? $m['image'] ?? null,
                        'url'         => $m['url'] ?? $m['link'] ?? null,
                    ];
                })
                ->values()
                ->all();

            // Normalise documents: consistent title + file_path + file_type.
            $data['documents'] = collect($aboutInfo->documents ?? [])
                ->map(function ($d, $i) {
                    return [
                        'id'        => $d['id'] ?? $i + 1,
                        'title'     => $d['title'] ?? $d['name'] ?? ('Document ' . ($i + 1)),
                        'file_path' => $d['file_path'] ?? $d['file_url'] ?? null,
                        'file_type' => $d['file_type'] ?? null,
                    ];
                })
                ->values()
                ->all();

            return $this->responseService->success(
                $data,
                'App information retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function termsAndConditions()
    {
        try {
            $terms = TermAndCondition::first();

            if (!$terms) {
                return $this->responseService->errorResponse(
                    'Terms and Conditions not found',
                    404
                );
            }

            return $this->responseService->success(
                [
                    'id'             => $terms->id,
                    'platform_logo'  => $terms->platform_logo,
                    'platform_name'  => $terms->platform_name,
                    'company_name'   => $terms->company_name,
                    'company_cin'    => $terms->company_cin,
                    'metadata'       => $terms->metadata,
                    'last_updated'   => $terms->last_updated,
                ],
                'Terms and Conditions retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function privacyPolicy()
    {
        try {
            $policy = PrivacyPolicy::first();

            if (!$policy) {
                return $this->responseService->errorResponse(
                    'Privacy Policy not found',
                    404
                );
            }

            return $this->responseService->success(
                [
                    'id'           => $policy->id,
                    'metadata'     => $policy->metadata,
                    'last_updated' => $policy->last_updated,
                ],
                'Privacy Policy retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function termsOfUse()
    {
        try {
            $termsOfUse = TermOfUse::first();

            if (!$termsOfUse) {
                return $this->responseService->errorResponse(
                    'Terms of Use not found',
                    404
                );
            }

            return $this->responseService->success(
                [
                    'id'           => $termsOfUse->id,
                    'metadata'     => $termsOfUse->metadata,
                    'last_updated' => $termsOfUse->last_updated,
                ],
                'Terms of Use retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function rulesAndRegulations(Request $request)
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return $this->responseService->errorResponse(
                    'Authentication required',
                    401
                );
            }

            $rules = RulesAndRegulation::where('organization_id', $user->organization_id)->first();

            if (!$rules) {
                return $this->responseService->errorResponse(
                    'Rules and Regulations not found',
                    404
                );
            }

            $content = $rules->content ?? [];

            return $this->responseService->success(
                [
                    'id'              => $rules->id,
                    'organization_id' => $rules->organization_id,
                    'sections'        => $content['sections'] ?? [],
                    'additional_info' => $content['additional_info'] ?? [],
                    'files'           => $content['files'] ?? [],
                    'last_updated'    => $content['last_updated'] ?? null,
                    'created_at'      => $rules->created_at,
                    'updated_at'      => $rules->updated_at,
                ],
                'Rules and Regulations retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    public function getCompleteCurriculumSimple()
    {
        try {
            $user = Auth::user();
            $organizationId = $user->organization_id;

            if (!$user || !$organizationId) {
                return $this->responseService->errorResponse(
                    'Authentication required or user not in organization',
                    401
                );
            }

            // Get all data separately and build hierarchy manually
            $standards = Standard::where('organization_id', $organizationId)
                ->where('is_active', true)
                ->orderBy('order')
                ->get();

            $sections = Section::whereIn('standard_id', $standards->pluck('id'))
                ->where('is_active', true)
                ->get();

            $subjects = Subject::where('organization_id', $organizationId)
                ->where('is_active', true)
                ->get();

            // Get all chapters with their topics
            $chapters = Chapter::labelled(Chapter::where('organization_id', $organizationId)
                ->with('topics')
                ->inOutline()
                ->get());

            // Get standard-subject relationships
            $standardSubjects = DB::table('standard_subjects')
                ->whereIn('standard_id', $standards->pluck('id'))
                ->get();

            // Get section-subject relationships
            $sectionSubjects = DB::table('section_subjects')
                ->whereIn('section_id', $sections->pluck('id'))
                ->get();

            // Build curriculum hierarchy
            $curriculum = $standards->map(function ($standard) use ($sections, $subjects, $chapters, $standardSubjects, $sectionSubjects) {

                // Standard level subjects
                $standardSubjectIds = $standardSubjects->where('standard_id', $standard->id)->pluck('subject_id');
                $standardSubjectsData = $subjects->whereIn('id', $standardSubjectIds);

                $standardSubjectsWithChapters = $standardSubjectsData->map(function ($subject) use ($standard, $chapters, $standardSubjects) {
                    $subjectChapters = $chapters->where('subject_id', $subject->id)
                        ->where('standard_id', $standard->id)
                        ->whereNull('section_id')
                        ->values();

                    $pivotData = $standardSubjects->where('standard_id', $standard->id)
                        ->where('subject_id', $subject->id)
                        ->first();

                    return [
                        'subject_id' => $subject->id,
                        'subject_name' => $subject->name,
                        'subject_code' => $subject->code,
                        'description' => $subject->description,
                        'is_active' => (bool)$subject->is_active,
                        'is_mandatory' => $pivotData ? (bool)$pivotData->is_mandatory : true,
                        'chapters' => $subjectChapters->map(function ($chapter) {
                            return $this->transformChapter($chapter);
                        })
                    ];
                });

                // Sections with their subjects
                $standardSections = $sections->where('standard_id', $standard->id)->map(function ($section) use ($subjects, $chapters, $sectionSubjects, $standard) {
                    $sectionSubjectIds = $sectionSubjects->where('section_id', $section->id)->pluck('subject_id');
                    $sectionSubjectsData = $subjects->whereIn('id', $sectionSubjectIds);

                    $sectionSubjectsWithChapters = $sectionSubjectsData->map(function ($subject) use ($section, $chapters, $standard) {
                        $subjectChapters = $chapters->where('subject_id', $subject->id)
                            ->where('standard_id', $standard->id)
                            ->where('section_id', $section->id)
                            ->values();

                        return [
                            'subject_id' => $subject->id,
                            'subject_name' => $subject->name,
                            'subject_code' => $subject->code,
                            'description' => $subject->description,
                            'is_active' => (bool)$subject->is_active,
                            'is_mandatory' => true,
                            'chapters' => $subjectChapters->map(function ($chapter) {
                                return $this->transformChapter($chapter);
                            })
                        ];
                    });

                    return [
                        'section_id' => $section->id,
                        'section_name' => $section->name,
                        'image' => $section->image,
                        'description' => $section->description,
                        'is_active' => (bool)$section->is_active,
                        'subjects' => $sectionSubjectsWithChapters
                    ];
                });

                return [
                    'standard_id' => $standard->id,
                    'standard_name' => $standard->name,
                    'standard_code' => $standard->code,
                    'board' => $standard->board,
                    'order' => $standard->order,
                    'is_active' => (bool)$standard->is_active,
                    'sections' => $standardSections,
                    'subjects' => $standardSubjectsWithChapters
                ];
            });

            return $this->responseService->success(
                [
                    'data' => $curriculum
                ],
                'Complete curriculum retrieved successfully'
            );
        } catch (Exception $e) {
            return $this->responseService->errorResponse(
                'An error occurred: ' . $e->getMessage(),
                500
            );
        }
    }

    // Helper method to transform chapter data
    private function transformChapter($chapter)
    {
        return [
            'chapter_id' => $chapter->id,
            'chapter_name' => $chapter->name,
            'description' => $chapter->description,
            'image_path' => $chapter->image_path,
            'pdf_path' => $chapter->pdf_path,
            'content_type' => $chapter->content_type,
            'file_path' => $chapter->file_path,
            'thumbnail' => $chapter->thumbnail,
            'duration' => $chapter->duration,
            'order' => $chapter->order,
            'is_free' => (bool)$chapter->is_free,
            'is_published' => (bool)$chapter->is_published,
            'metadata' => $chapter->metadata,
            'section_id' => $chapter->section_id,
            'standard_id' => $chapter->standard_id,
            'subject_id' => $chapter->subject_id,
            'topics' => $chapter->topics->map(function ($topic) {
                return [
                    'topic_id' => $topic->id,
                    'topic_name' => $topic->topic_name,
                    'topic_content' => $topic->topic_content,
                    'image_path' => $topic->image_path,
                    'pdf_path' => $topic->pdf_path,
                    'chapter_id' => $topic->chapter_id
                ];
            })
        ];
    }
}
